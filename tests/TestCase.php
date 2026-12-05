<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Un mardi en pleine journée : les résultats ne dépendent pas de la date d'exécution.
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-08 11:00'));
    }
    //
}
