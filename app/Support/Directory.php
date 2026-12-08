<?php

namespace App\Support;

use LDAP\Connection;

/** Annuaire de l'entreprise (Active Directory), toujours interrogé en LDAPS. */
class Directory
{
    /** Personnes dont le compte n'est pas désactivé. */
    private const ACTIVE = '(objectCategory=person)(objectClass=user)(!(userAccountControl:1.2.840.113556.1.4.803:=2))';

    private const INVALID_CREDENTIALS = 49;

    private ?Connection $service = null;

    private ?string $host = null;

    public static function enabled(): bool
    {
        return (bool) config('ldap.enabled');
    }

    /** « DOMAINE\prenom.nom » et « prenom.nom@domaine » désignent le même compte que « prenom.nom ». */
    public static function shortName(string $username): string
    {
        return preg_replace(['/^.*\\\\/', '/@.*$/'], '', trim($username));
    }

    public function authenticate(string $username, string $password): bool
    {
        // Un mot de passe vide ouvrirait une connexion anonyme, que le serveur accepte.
        if ($password === '' || str_contains($password, "\0") || ! $person = $this->find($username)) {
            return false;
        }

        $connection = $this->open($this->host);

        if (@ldap_bind($connection, $person['dn'], $password)) {
            return true;
        }

        if (ldap_errno($connection) === self::INVALID_CREDENTIALS) {
            return false;
        }

        throw new DirectoryUnavailable('LDAP : '.ldap_error($connection));
    }

    /** Compte actif portant exactement cet identifiant. */
    public function find(string $username): ?array
    {
        return $this->query('(sAMAccountName='.ldap_escape($username, '', LDAP_ESCAPE_FILTER).')', 1)[0] ?? null;
    }

    /** Comptes actifs dont le nom ou l'identifiant contient le texte. */
    public function search(string $term, int $limit = 8): array
    {
        $term = ldap_escape($term, '', LDAP_ESCAPE_FILTER);

        return $this->query("(|(displayName=*{$term}*)(sAMAccountName=*{$term}*))", $limit);
    }

    private function query(string $filter, int $limit): array
    {
        $connection = $this->service();
        $result = @ldap_search($connection, (string) config('ldap.base_dn'), '(&'.self::ACTIVE.$filter.')',
            ['samaccountname', 'displayname', 'telephonenumber'], 0, $limit, 8);

        if (! $result) {
            throw new DirectoryUnavailable('LDAP : '.ldap_error($connection));
        }

        $entries = ldap_get_entries($connection, $result);
        $people = [];

        for ($i = 0; $i < ($entries['count'] ?? 0); $i++) {
            $entry = $entries[$i];
            $people[] = [
                'dn' => $entry['dn'],
                'username' => $entry['samaccountname'][0],
                'name' => $entry['displayname'][0] ?? $entry['samaccountname'][0],
                'phone' => $entry['telephonenumber'][0] ?? null,
            ];
        }

        return $people;
    }

    /** Connexion du compte de service, sur le premier serveur qui répond. */
    private function service(): Connection
    {
        if ($this->service) {
            return $this->service;
        }

        $error = 'aucun serveur ldaps:// configuré';

        foreach ((array) config('ldap.hosts') as $host) {
            if (! str_starts_with($host, 'ldaps://')) {
                continue;
            }

            $connection = $this->open($host);

            if (config('ldap.bind_password') && @ldap_bind($connection, config('ldap.bind_dn'), config('ldap.bind_password'))) {
                $this->host = $host;

                return $this->service = $connection;
            }

            $error = ldap_error($connection);

            // Mot de passe du compte de service refusé : insister ailleurs finirait par le bloquer.
            if (ldap_errno($connection) === self::INVALID_CREDENTIALS) {
                break;
            }
        }

        throw new DirectoryUnavailable('LDAP : '.$error);
    }

    private function open(string $host): Connection
    {
        if (! extension_loaded('ldap')) {
            throw new DirectoryUnavailable('L\'extension PHP « ldap » n\'est pas activée.');
        }

        // Réglages TLS globaux : à poser avant la connexion. Le certificat du serveur est toujours vérifié.
        if (is_file($ca = (string) config('ldap.ca_file'))) {
            ldap_set_option(null, LDAP_OPT_X_TLS_CACERTFILE, $ca);
        }
        ldap_set_option(null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_DEMAND);

        $connection = ldap_connect($host);
        ldap_set_option($connection, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($connection, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($connection, LDAP_OPT_NETWORK_TIMEOUT, 5);
        ldap_set_option($connection, LDAP_OPT_TIMELIMIT, 8);

        return $connection;
    }
}
