<?php

namespace App\Http\Controllers;

use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Support\Alerts;
use App\Support\Audit;
use App\Support\LeavePdf;
use App\Support\WorkCalendar;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Demandes de congé : l'agent la dépose, ses chefs la reçoivent, la visualisent et la téléchargent. */
class LeaveController extends Controller
{
    private const MAX_SPAN_DAYS = 120;

    private const MAX_SIGNATURE_BYTES = 200_000;

    public function index(Request $request)
    {
        $me = $request->user();

        return view('leaves.index', [
            'received' => $me->canValidate()
                ? LeaveRequest::receivedBy($me)->with(['user', 'section', 'service'])->latest()->paginate(15, pageName: 'recues')
                : null,
            'mine' => $me->role->canDeclare()
                ? LeaveRequest::where('user_id', $me->id)->latest()->limit(30)->get()
                : collect(),
        ]);
    }

    public function create(Request $request)
    {
        $me = $request->user();
        abort_unless($me->service_id, 403, 'Votre compte n\'est rattaché à aucun service.');

        $last = LeaveRequest::where('user_id', $me->id)->latest()->first();
        $unit = $me->section ? $me->service->name.' / '.$me->section->name : $me->service->name;

        return view('leaves.create', [
            'last' => $last,
            'unit' => $unit,
            'employee' => $last?->employee ?? config('leave.employer'),
            'holidays' => Holiday::where('day', '>=', today()->subDay())->pluck('day')->map(fn ($d) => $d->format('Y-m-d'))->all(),
            'workdays' => WorkCalendar::WORKDAYS,
        ]);
    }

    public function store(Request $request)
    {
        $me = $request->user();
        abort_unless($me->service_id, 403, 'Votre compte n\'est rattaché à aucun service.');

        $data = $request->validate([
            'civility' => ['required', Rule::in(['Mme', 'Mlle', 'Mr'])],
            'employee' => ['nullable', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:150'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'exceptional' => ['nullable', 'in:'.implode(',', array_keys(LeaveRequest::EXCEPTIONAL))],
            'unpaid_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'signature' => ['required', 'string', 'max:'.(self::MAX_SIGNATURE_BYTES * 2)],
        ]);

        $start = Carbon::parse($data['starts_on']);
        $end = Carbon::parse($data['ends_on']);

        if ($start->diffInDays($end) > self::MAX_SPAN_DAYS) {
            throw ValidationException::withMessages(['ends_on' => 'La période ne peut pas dépasser '.self::MAX_SPAN_DAYS.' jours.']);
        }

        [$working, $off, $resume] = LeaveRequest::span($start, $end);

        if ($working < 1) {
            throw ValidationException::withMessages(['ends_on' => 'Cette période ne contient aucun jour ouvrable.']);
        }

        $max = LeaveRequest::EXCEPTIONAL[$data['exceptional'] ?? ''][2] ?? null;
        if ($max !== null && $working > $max) {
            [$label, $duration] = LeaveRequest::EXCEPTIONAL[$data['exceptional']];
            throw ValidationException::withMessages(['ends_on' => "Le congé exceptionnel « {$label} » est limité à {$duration} ouvrables : vous en demandez {$working}."]);
        }

        $leave = LeaveRequest::create([
            'user_id' => $me->id,
            'service_id' => $me->service_id,
            'section_id' => $me->section_id,
            'civility' => $data['civility'],
            'name' => mb_convert_case(mb_strtolower($me->name), MB_CASE_TITLE),
            'employee' => $data['employee'] ?? null,
            'unit' => $data['unit'],
            'starts_on' => $start,
            'ends_on' => $end,
            'working_days' => $working,
            'days_off' => $off,
            'resumes_on' => $resume,
            'exceptional' => $data['exceptional'] ?? null,
            'unpaid_days' => (int) ($data['unpaid_days'] ?? 0),
            'signature' => $this->signature($data['signature']),
        ]);

        Audit::log('leave', "Demande du {$start->format('d/m/Y')} au {$end->format('d/m/Y')}");
        Alerts::leaveSubmitted($leave->load(['user', 'service']));

        return redirect()->route('leaves.show', $leave)->with('success', 'Demande envoyée à vos chefs.');
    }

    public function show(Request $request, LeaveRequest $leave)
    {
        $me = $request->user();
        abort_unless($leave->canBeSeenBy($me), 403);

        // La première consultation par un chef est signalée à l'agent.
        if (! $leave->isOwnedBy($me) && ! $leave->seen_at) {
            $leave->forceFill(['seen_at' => now(), 'seen_by' => $me->id])->save();
            Alerts::leaveSeen($leave, $me);
        }

        return view('leaves.show', ['leave' => $leave->load(['user', 'seenBy'])]);
    }

    public function pdf(Request $request, LeaveRequest $leave)
    {
        $me = $request->user();
        abort_unless($leave->canBeSeenBy($me), 403);

        if (! $leave->isOwnedBy($me) && ! $leave->seen_at) {
            $leave->forceFill(['seen_at' => now(), 'seen_by' => $me->id])->save();
            Alerts::leaveSeen($leave, $me);
        }

        return response(LeavePdf::render($leave), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('ouvrir') ? 'inline' : 'attachment').'; filename="'.$leave->fileName().'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** L'agent peut retirer sa demande tant qu'aucun chef ne l'a consultée. */
    public function destroy(Request $request, LeaveRequest $leave)
    {
        abort_unless($leave->isOwnedBy($request->user()), 403);
        abort_if($leave->seen_at, 409, 'Cette demande a déjà été consultée par un chef.');

        $leave->delete();
        Audit::log('leave', 'Demande retirée');

        return redirect()->route('leaves.index')->with('success', 'Demande retirée.');
    }

    /** N'accepte qu'une vraie image PNG de taille raisonnable : elle est réaffichée telle quelle dans la page. */
    private function signature(string $dataUrl): string
    {
        $fail = fn () => throw ValidationException::withMessages(['signature' => 'Signez dans le cadre prévu avant d\'envoyer.']);

        if (! str_starts_with($dataUrl, 'data:image/png;base64,')) {
            $fail();
        }

        $binary = base64_decode(substr($dataUrl, 22), true);
        $info = $binary === false || strlen($binary) > self::MAX_SIGNATURE_BYTES ? false : @getimagesizefromstring($binary);

        if (! $info || $info[2] !== IMAGETYPE_PNG || $info[0] > 1200 || $info[1] > 600) {
            $fail();
        }

        $image = @imagecreatefromstring($binary);

        if (! $image) {
            $fail();
        }

        // Un cadre resté vide n'est pas une signature.
        $inked = false;

        for ($x = 0; $x < $info[0] && ! $inked; $x += 3) {
            for ($y = 0; $y < $info[1]; $y += 3) {
                $pixel = imagecolorsforindex($image, imagecolorat($image, $x, $y));

                if ($pixel['alpha'] < 100 && ($pixel['red'] + $pixel['green'] + $pixel['blue']) < 700) {
                    $inked = true;
                    break;
                }
            }
        }

        if (! $inked) {
            $fail();
        }

        // Réencodée : ce qui est stocké est exactement une image PNG, rien d'autre.
        imagesavealpha($image, true);
        ob_start();
        imagepng($image, null, 9);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }
}
