<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Una vez autorizada una cotización, todas sus versiones quedan autorizadas.
     * Esto restaura la autorización de las versiones editadas que la perdieron.
     */
    public function up(): void
    {
        $rootIds = DB::table('quotes')
            ->whereNotNull('root_quote_id')
            ->distinct()
            ->pluck('root_quote_id');

        foreach ($rootIds as $rootId) {
            $authorization = DB::table('quotes')
                ->where('root_quote_id', $rootId)
                ->whereNotNull('authorized_at')
                ->orderByDesc('version')
                ->orderByDesc('id')
                ->first(['authorized_at', 'authorized_by_user_id']);

            if (!$authorization) {
                continue;
            }

            DB::table('quotes')
                ->where('root_quote_id', $rootId)
                ->whereNull('authorized_at')
                ->update([
                    'authorized_at' => $authorization->authorized_at,
                    'authorized_by_user_id' => $authorization->authorized_by_user_id,
                ]);
        }
    }

    /**
     * La autorización heredada no se puede revertir sin saber qué versiones
     * contaban con autorización propia antes de la migración.
     */
    public function down(): void
    {
        //
    }
};
