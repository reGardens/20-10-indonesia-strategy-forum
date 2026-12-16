<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('isf_activity_logs')) {
            Schema::create('isf_activity_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('user_name', 255)->nullable();
                $table->string('user_role', 64)->nullable();
                $table->string('type', 64)->index();
                $table->string('type_label', 100);
                $table->string('action', 64)->index();
                $table->string('action_label', 150);
                $table->string('subject_type', 150)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->string('target_label', 500)->nullable();
                $table->string('category', 100)->nullable();
                $table->string('detail', 500)->nullable();
                $table->string('status', 64)->nullable();
                $table->string('url', 500)->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->index(['created_at', 'id']);
                $table->index(['subject_type', 'subject_id']);
            });

            $this->backfillExistingActivities();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('isf_activity_logs');
    }

    private function backfillExistingActivities(): void
    {
        $now = now();
        $rows = [];

        $usersById = Schema::hasTable('users')
            ? DB::table('users')->get(['id', 'name'])->keyBy('id')
            : collect();

        $rolesByUser = [];
        if (Schema::hasTable('model_has_roles') && Schema::hasTable('roles')) {
            $roleRows = DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_type', 'App\\Models\\User')
                ->get(['model_has_roles.model_id', 'roles.name']);
            foreach ($roleRows as $rr) {
                $rolesByUser[$rr->model_id] = $rolesByUser[$rr->model_id] ?? $rr->name;
            }
        }

        $seenSlugs = [];

        if (Schema::hasTable('isf_letters')) {
            foreach (DB::table('isf_letters')->orderBy('id')->get() as $l) {
                if (! empty($l->slug)) {
                    $seenSlugs[$l->slug] = true;
                }
                $u = $l->user_id ? ($usersById[$l->user_id] ?? null) : null;
                $ts = $l->updated_at ?? $l->created_at ?? $now;
                $url = $l->link_url ?: (($l->moderation_status ?? '') === 'disetujui'
                    ? '/artikel/'.($l->category ?: 'opini').'/'.$l->slug
                    : '/cms/surat-pembaca/'.$l->id);
                $rows[] = [
                    'user_id' => $l->user_id,
                    'user_name' => $u?->name ?: ($l->sender_name ?: 'Pengguna'),
                    'user_role' => $l->user_id ? ($rolesByUser[$l->user_id] ?? 'member') : 'member',
                    'type' => 'artikel',
                    'type_label' => 'Artikel / Naskah',
                    'action' => 'created',
                    'action_label' => 'membuat artikel terbaru',
                    'subject_type' => 'App\\Models\\Isf\\Letter',
                    'subject_id' => $l->id,
                    'target_label' => $l->title,
                    'category' => strtolower((string) ($l->category ?: 'opini')),
                    'detail' => 'Kategori: '.($l->category ?: 'Opini'),
                    'status' => $l->moderation_status ?: 'pending',
                    'url' => $url,
                    'meta' => null,
                    'created_at' => $ts,
                    'updated_at' => $ts,
                ];
            }
        }

        if (Schema::hasTable('isf_articles')) {
            foreach (DB::table('isf_articles')->orderBy('id')->get() as $a) {
                if (! empty($a->slug) && isset($seenSlugs[$a->slug])) {
                    continue;
                }
                $u = $a->user_id ? ($usersById[$a->user_id] ?? null) : null;
                $role = $a->user_id
                    ? ($rolesByUser[$a->user_id] ?? ($a->is_by_member ? 'member' : 'admin'))
                    : ($a->is_by_member ? 'member' : 'admin');
                $ts = $a->updated_at ?? $a->created_at ?? $now;
                $isUpdated = ! empty($a->updated_at) && ! empty($a->created_at) && $a->updated_at > $a->created_at;
                $cat = strtolower((string) ($a->category ?: 'kebijakan'));
                $rows[] = [
                    'user_id' => $a->user_id,
                    'user_name' => $u?->name ?: ($a->author_name ?: 'Redaksi ISF'),
                    'user_role' => $role,
                    'type' => 'artikel',
                    'type_label' => 'Artikel',
                    'action' => $isUpdated ? 'updated' : 'created',
                    'action_label' => $isUpdated ? 'memperbarui artikel' : 'membuat artikel terbaru',
                    'subject_type' => 'App\\Models\\Isf\\Article',
                    'subject_id' => $a->id,
                    'target_label' => $a->title,
                    'category' => $cat,
                    'detail' => 'Kategori: '.($a->category ?: 'Kebijakan'),
                    'status' => $a->status ?: 'draf',
                    'url' => ($a->status ?? '') === 'terbit'
                        ? ($a->link_url ?: "/artikel/{$cat}/{$a->slug}")
                        : "/cms/artikel/{$a->id}/edit",
                    'meta' => null,
                    'created_at' => $ts,
                    'updated_at' => $ts,
                ];
            }
        }

        if (Schema::hasTable('isf_tokoh_reviews') && Schema::hasTable('isf_tokohs')) {
            $tokohs = DB::table('isf_tokohs')->get(['id', 'name', 'slug', 'position'])->keyBy('id');
            foreach (DB::table('isf_tokoh_reviews')->orderBy('id')->get() as $r) {
                $u = $r->user_id ? ($usersById[$r->user_id] ?? null) : null;
                $t = $tokohs[$r->tokoh_id] ?? null;
                $ts = $r->created_at ?? $now;
                $rows[] = [
                    'user_id' => $r->user_id,
                    'user_name' => $u?->name ?: 'Pengguna',
                    'user_role' => $r->user_id ? ($rolesByUser[$r->user_id] ?? 'member') : 'member',
                    'type' => 'rating',
                    'type_label' => 'Rating Sosok',
                    'action' => 'created',
                    'action_label' => "memberi rating ★ {$r->rating}/5 untuk",
                    'subject_type' => 'App\\Models\\Isf\\TokohReview',
                    'subject_id' => $r->id,
                    'target_label' => $t?->name ?: 'Tokoh ISF',
                    'category' => 'sosok',
                    'detail' => $r->body ?: 'Tanpa ulasan teks',
                    'status' => 'tercatat',
                    'url' => $t?->slug ? '/sosok/'.$t->slug : '/sosok',
                    'meta' => json_encode(['rating' => (int) $r->rating, 'tokoh_slug' => $t?->slug, 'tokoh_title' => $t?->position]),
                    'created_at' => $ts,
                    'updated_at' => $ts,
                ];
            }
        }

        if (Schema::hasTable('isf_survey_responses') && Schema::hasTable('isf_surveys')) {
            $surveys = DB::table('isf_surveys')->get(['id', 'title', 'slug', 'topic'])->keyBy('id');
            foreach (DB::table('isf_survey_responses')->orderBy('id')->get() as $s) {
                $u = $s->user_id ? ($usersById[$s->user_id] ?? null) : null;
                $sv = $surveys[$s->survey_id] ?? null;
                $ts = $s->updated_at ?? $s->created_at ?? $now;
                $rows[] = [
                    'user_id' => $s->user_id,
                    'user_name' => $u?->name ?: 'Pengguna',
                    'user_role' => $s->user_id ? ($rolesByUser[$s->user_id] ?? 'member') : 'member',
                    'type' => 'survei',
                    'type_label' => 'Survei',
                    'action' => $s->status === 'completed' ? 'created' : 'updated',
                    'action_label' => $s->status === 'completed' ? 'telah mengisi survei' : 'menyimpan draft survei',
                    'subject_type' => 'App\\Models\\Isf\\SurveyResponse',
                    'subject_id' => $s->id,
                    'target_label' => $sv?->title ?: 'Survei Opini Publik',
                    'category' => strtolower((string) ($sv?->topic ?: 'survei')),
                    'detail' => $s->status === 'completed' ? 'Jawaban sudah dikirim' : 'Draft tersimpan',
                    'status' => $s->status === 'completed' ? 'selesai' : 'draft',
                    'url' => $sv?->slug ? '/survei/'.$sv->slug : '/survei',
                    'meta' => json_encode(['survey_id' => $s->survey_id, 'survey_slug' => $sv?->slug, 'topic' => $sv?->topic, 'raw_status' => $s->status]),
                    'created_at' => $ts,
                    'updated_at' => $ts,
                ];
            }
        }

        if (Schema::hasTable('isf_member_reports')) {
            foreach (DB::table('isf_member_reports')->orderBy('id')->get() as $rep) {
                $u = $rep->user_id ? ($usersById[$rep->user_id] ?? null) : null;
                $ts = $rep->created_at ?? $now;
                $rows[] = [
                    'user_id' => $rep->user_id,
                    'user_name' => $u?->name ?: 'Pengguna',
                    'user_role' => $rep->user_id ? ($rolesByUser[$rep->user_id] ?? 'member') : 'member',
                    'type' => 'report',
                    'type_label' => 'Report',
                    'action' => 'created',
                    'action_label' => 'mengirim report',
                    'subject_type' => 'App\\Models\\Isf\\MemberReport',
                    'subject_id' => $rep->id,
                    'target_label' => $rep->subject,
                    'category' => strtolower((string) ($rep->category ?: 'lainnya')),
                    'detail' => $rep->category ?: 'lainnya',
                    'status' => $rep->status ?: 'pending',
                    'url' => '/cms/laporan-member/'.$rep->id,
                    'meta' => null,
                    'created_at' => $ts,
                    'updated_at' => $ts,
                ];
            }
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('isf_activity_logs')->insert($chunk);
        }
    }
};
