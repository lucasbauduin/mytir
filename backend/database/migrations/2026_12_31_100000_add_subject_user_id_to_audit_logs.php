<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const REGISTRATION_ACTIONS = ['REGISTRATION_CREATED', 'REGISTRATION_SERIES_CHANGED', 'REGISTRATION_CANCELLED', 'REGISTRATION_CORRECTION'];

    private const RESULT_ACTIONS = ['RESULT_RECORDED', 'RESULT_CORRECTED'];

    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('subject_user_id')->nullable()->after('actor_id');

            $table->index(['subject_user_id', 'created_at'], 'audit_logs_subject_created_index');
            $table->foreign('subject_user_id', 'audit_logs_subject_user_id_foreign')
                ->references('id')->on('users')->restrictOnDelete();
        });

        $this->backfill();
    }

    /**
     * Rattache les entrées antérieures au compétiteur concerné. Seule exception documentée à l'ajout seul :
     * elle passe par le query builder (hors modèle AuditLog), n'écrit que subject_user_id et uniquement
     * là où il est encore NULL ; elle est donc rejouable sans effet. Les entrées non rattachables restent NULL.
     */
    public function backfill(): void
    {
        DB::table('audit_logs')
            ->whereNull('subject_user_id')
            ->whereIn('action', [...self::REGISTRATION_ACTIONS, ...self::RESULT_ACTIONS])
            ->orderBy('id')
            ->chunkById(200, function ($logs) {
                foreach ($logs as $log) {
                    $new = json_decode((string) $log->new_values, true);
                    if (! is_array($new)) {
                        continue;
                    }

                    $userId = in_array($log->action, self::RESULT_ACTIONS, true)
                        ? $this->userIdFromRegistration($new['registration_id'] ?? null)
                        : $this->userIdFromUuid($new['competitor_id'] ?? null);

                    if ($userId !== null) {
                        DB::table('audit_logs')->where('id', $log->id)->whereNull('subject_user_id')->update(['subject_user_id' => $userId]);
                    }
                }
            });
    }

    private function userIdFromUuid(mixed $uuid): ?int
    {
        return is_string($uuid) && $uuid !== '' ? DB::table('users')->where('uuid', $uuid)->value('id') : null;
    }

    private function userIdFromRegistration(mixed $uuid): ?int
    {
        return is_string($uuid) && $uuid !== '' ? DB::table('registrations')->where('uuid', $uuid)->value('user_id') : null;
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropForeign('audit_logs_subject_user_id_foreign');
            $table->dropIndex('audit_logs_subject_created_index');
            $table->dropColumn('subject_user_id');
        });
    }
};
