<?php

namespace App\Models;

use App\Core\Auth;

final class EvaluasiModel extends Model
{
    public static function allForUser(array $user): array
    {
        if (Auth::isAdmin($user)) {
            $rows = self::all("SELECT * FROM evaluasi ORDER BY periode DESC");
        } else {
            $rows = self::all(
                "SELECT * FROM evaluasi WHERE id_departemen = ? ORDER BY periode DESC",
                [$user['id_departemen'] ?? '']
            );
        }

        foreach ($rows as &$ev) {
            $ev['nilai_soliditas'] = (int)($ev['nilai_soliditas'] ?? 0);
            $ev['nilai_kolaborasi'] = (int)($ev['nilai_kolaborasi'] ?? 0);
        }
        unset($ev);

        return $rows;
    }
}
