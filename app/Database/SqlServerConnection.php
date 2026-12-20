<?php

namespace App\Database;

use Illuminate\Database\SqlServerConnection as BaseConnection;

/**
 * Le pilote SQL Server renvoie toujours les bigint (identifiants, colonnes *_id et *_by) sous forme de texte, même avec
 * SQLSRV_ATTR_FETCHES_NUMERIC_TYPE. L'application compare des identifiants avec === : on les remet en entiers.
 */
class SqlServerConnection extends BaseConnection
{
    public function select($query, $bindings = [], $useReadPdo = true, array $fetchUsing = [])
    {
        $rows = parent::select($query, $bindings, $useReadPdo, $fetchUsing);

        foreach ($rows as $row) {
            foreach ($row as $column => $value) {
                if (is_string($value) && ($column === 'id' || str_ends_with($column, '_id') || str_ends_with($column, '_by')) && ctype_digit($value)) {
                    $row->$column = (int) $value;
                }
            }
        }

        return $rows;
    }
}
