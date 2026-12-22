<?php

namespace App\Services\Isf;

use App\Models\Isf\ActivityLog;
use App\Models\Isf\Ad;
use App\Models\Isf\Alert;
use App\Models\Isf\Article;
use App\Models\Isf\Banner;
use App\Models\Isf\Briefing;
use App\Models\Isf\CaseEvent;
use App\Models\Isf\CaseTimeline;
use App\Models\Isf\Category;
use App\Models\Isf\Chart;
use App\Models\Isf\DatabasePeraturan;
use App\Models\Isf\Infographic;
use App\Models\Isf\KategoriLembaga;
use App\Models\Isf\LegalGlossary;
use App\Models\Isf\LegalTerm;
use App\Models\Isf\Letter;
use App\Models\Isf\MemberInteraction;
use App\Models\Isf\MemberReport;
use App\Models\Isf\ParliamentSeat;
use App\Models\Isf\PolicyBrief;
use App\Models\Isf\PolicySector;
use App\Models\Isf\PolicyTracker;
use App\Models\Isf\PublicQuote;
use App\Models\Isf\Qris;
use App\Models\Isf\ReaderPoll;
use App\Models\Isf\Setting;
use App\Models\Isf\SosokIssue;
use App\Models\Isf\SosokPolicy;
use App\Models\Isf\Survey;
use App\Models\Isf\SurveyResponse;
use App\Models\Isf\Tokoh;
use App\Models\Isf\TokohReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ActivityLogService
{
    private static int $suppressDepth = 0;

    /**
     * Suppress observer-based logging during internal side-effect updates
     * (e.g., auto-resequencing running_text_order / top_rank_order or letter mirrors).
     */
    public static function withoutLogging(callable $callback): mixed
    {
        self::$suppressDepth++;
        try {
            return $callback();
        } finally {
            self::$suppressDepth = max(0, self::$suppressDepth - 1);
        }
    }

    public static function isSuppressed(): bool
    {
        return self::$suppressDepth > 0;
    }

    public static function recordModelEvent(Model $model, string $action): void
    {
        if (self::isSuppressed()) {
            return;
        }

        if ($model instanceof ActivityLog) {
            return;
        }

        // Skip CLI seed migrations unless running tests or an explicit authenticated user exists
        if (app()->runningInConsole() && ! app()->runningUnitTests() && ! Auth::check()) {
            return;
        }

        if ($action === 'updated') {
            $changed = array_diff(array_keys($model->getChanges()), ['updated_at']);
            if ($model instanceof User) {
                $changed = array_diff($changed, ['remember_token']);
            }
            if (empty($changed)) {
                return;
            }
        }

        try {
            $payload = self::buildPayload($model, $action);
            if ($payload === null) {
                return;
            }

            ActivityLog::query()->create($payload);
        } catch (\Throwable) {
            // Never break primary write operations if activity table isn't ready
        }
    }

    public static function recordCustom(
        string $type,
        string $typeLabel,
        string $action,
        string $actionLabel,
        ?Model $subject = null,
        ?string $targetLabel = null,
        ?string $category = null,
        ?string $detail = null,
        ?string $status = null,
        ?string $url = null,
        ?array $meta = null,
    ): void {
        if (self::isSuppressed()) {
            return;
        }

        try {
            [$userId, $userName, $userRole] = self::resolveActor($subject);
            ActivityLog::query()->create([
                'user_id' => $userId,
                'user_name' => $userName,
                'user_role' => $userRole,
                'type' => $type,
                'type_label' => $typeLabel,
                'action' => $action,
                'action_label' => $actionLabel,
                'subject_type' => $subject ? $subject::class : null,
                'subject_id' => $subject?->getKey(),
                'target_label' => $targetLabel ? Str::limit($targetLabel, 480, '...') : null,
                'category' => $category ? strtolower($category) : null,
                'detail' => $detail ? Str::limit($detail, 480, '...') : null,
                'status' => $status,
                'url' => $url,
                'meta' => $meta,
            ]);
        } catch (\Throwable) {
            // Never break primary request flow
        }
    }

    private static function buildPayload(Model $model, string $action): ?array
    {
        [$userId, $userName, $userRole] = self::resolveActor($model);
        $changedFields = $action === 'updated'
            ? array_values(array_diff(array_keys($model->getChanges()), ['updated_at', 'remember_token']))
            : [];

        $changedText = ! empty($changedFields)
            ? ' · Diubah: '.implode(', ', array_slice($changedFields, 0, 5)).(count($changedFields) > 5 ? ', ...' : '')
            : '';

        if ($model instanceof Article) {
            if (! Auth::check() && ! $model->user_id && ! empty($model->author_name)) {
                $userName = (string) $model->author_name;
                $userRole = $model->is_by_member ? 'member' : 'admin';
            }
            $cat = strtolower((string) ($model->category ?: 'kebijakan'));

            return [
                'user_id' => $userId,
                'user_name' => $userName,
                'user_role' => $userRole,
                'type' => 'artikel',
                'type_label' => 'Artikel',
                'action' => $action,
                'action_label' => match ($action) {
                    'created' => 'membuat artikel terbaru',
                    'deleted' => 'menghapus artikel',
                    default => 'memperbarui artikel',
                },
                'subject_type' => Article::class,
                'subject_id' => $model->id,
                'target_label' => Str::limit((string) $model->title, 480, '...'),
                'category' => $cat,
                'detail' => 'Kategori: '.($model->category ?: 'Kebijakan').$changedText,
                'status' => $action === 'deleted' ? 'dihapus' : ($model->status ?: 'draf'),
                'url' => $action === 'deleted' ? null : ($model->status === 'terbit' ? $model->publicUrl() : '/cms/artikel/'.$model->id.'/edit'),
                'meta' => ! empty($changedFields) ? ['changed' => $changedFields] : null,
            ];
        }

        if ($model instanceof Letter) {
            if (! Auth::check() && ! $model->user_id && ! empty($model->sender_name)) {
                $userName = (string) $model->sender_name;
                $userRole = 'member';
            }

            return [
                'user_id' => $userId,
                'user_name' => $userName,
                'user_role' => $userRole,
                'type' => 'artikel',
                'type_label' => 'Artikel / Naskah',
                'action' => $action,
                'action_label' => match ($action) {
                    'created' => 'membuat artikel terbaru',
                    'deleted' => 'menghapus artikel',
                    default => 'memperbarui artikel',
                },
                'subject_type' => Letter::class,
                'subject_id' => $model->id,
                'target_label' => Str::limit((string) $model->title, 480, '...'),
                'category' => strtolower((string) ($model->category ?: 'opini')),
                'detail' => 'Kategori: '.($model->category ?: 'Opini').$changedText,
                'status' => $action === 'deleted' ? 'dihapus' : ($model->moderation_status ?: 'pending'),
                'url' => $action === 'deleted' ? null : ($model->link_url ?: '/cms/surat-pembaca/'.$model->id),
                'meta' => ! empty($changedFields) ? ['changed' => $changedFields] : null,
            ];
        }

        if ($model instanceof TokohReview) {
            $tokoh = $model->tokoh()->first(['id', 'name', 'slug', 'position']);

            return [
                'user_id' => $userId,
                'user_name' => $userName,
                'user_role' => $userRole,
                'type' => 'rating',
                'type_label' => 'Rating Sosok',
                'action' => $action,
                'action_label' => $action === 'deleted'
                    ? 'menghapus rating sosok'
                    : "memberi rating ★ {$model->rating}/5 untuk",
                'subject_type' => TokohReview::class,
                'subject_id' => $model->id,
                'target_label' => $tokoh?->name ?: 'Tokoh ISF',
                'category' => 'sosok',
                'detail' => $model->body ?: 'Tanpa ulasan teks',
                'status' => $action === 'deleted' ? 'dihapus' : 'tercatat',
                'url' => $action === 'deleted' ? null : ($tokoh?->slug ? '/sosok/'.$tokoh->slug : '/sosok'),
                'meta' => [
                    'rating' => (int) $model->rating,
                    'tokoh_slug' => $tokoh?->slug,
                    'tokoh_title' => $tokoh?->position,
                ],
            ];
        }

        if ($model instanceof SurveyResponse) {
            $survey = $model->survey()->first(['id', 'title', 'slug', 'topic']);

            return [
                'user_id' => $userId,
                'user_name' => $userName,
                'user_role' => $userRole,
                'type' => 'survei',
                'type_label' => 'Survei',
                'action' => $action,
                'action_label' => $action === 'deleted'
                    ? 'menghapus jawaban survei'
                    : ($model->status === 'completed' ? 'telah mengisi survei' : 'menyimpan draft survei'),
                'subject_type' => SurveyResponse::class,
                'subject_id' => $model->id,
                'target_label' => $survey?->title ?: 'Survei Opini Publik',
                'category' => strtolower((string) ($survey?->topic ?: 'survei')),
                'detail' => $model->status === 'completed' ? 'Jawaban sudah dikirim' : 'Draft tersimpan',
                'status' => $action === 'deleted' ? 'dihapus' : ($model->status === 'completed' ? 'selesai' : 'draft'),
                'url' => $action === 'deleted' ? null : ($survey?->slug ? '/survei/'.$survey->slug : '/survei'),
                'meta' => [
                    'survey_id' => $model->survey_id,
                    'survey_slug' => $survey?->slug,
                    'topic' => $survey?->topic,
                    'raw_status' => $model->status,
                ],
            ];
        }

        if ($model instanceof MemberReport) {
            return [
                'user_id' => $userId,
                'user_name' => $userName,
                'user_role' => $userRole,
                'type' => 'report',
                'type_label' => 'Report',
                'action' => $action,
                'action_label' => match ($action) {
                    'created' => 'mengirim report',
                    'deleted' => 'menghapus report',
                    default => 'memperbarui report',
                },
                'subject_type' => MemberReport::class,
                'subject_id' => $model->id,
                'target_label' => Str::limit((string) $model->subject, 480, '...'),
                'category' => strtolower((string) ($model->category ?: 'lainnya')),
                'detail' => ($model->category_label ?: $model->category ?: 'Lainnya').$changedText,
                'status' => $action === 'deleted' ? 'dihapus' : ($model->status ?: 'pending'),
                'url' => $action === 'deleted' ? null : '/cms/laporan-member/'.$model->id,
                'meta' => ! empty($changedFields) ? ['changed' => $changedFields] : null,
            ];
        }

        if ($model instanceof MemberInteraction) {
            $map = app(MemberInteractionService::class)->hydrateItemsMap(collect([$model]));
            $meta = $map[$model->item_type.':'.$model->item_id] ?? null;
            $actionWord = $model->action_type === MemberInteraction::ACTION_SAVE ? 'menyimpan' : 'menyukai';
            $unActionWord = $model->action_type === MemberInteraction::ACTION_SAVE ? 'membatalkan simpan' : 'membatalkan suka';

            return [
                'user_id' => $userId,
                'user_name' => $userName,
                'user_role' => $userRole,
                'type' => 'interaksi',
                'type_label' => 'Save & Like',
                'action' => $action,
                'action_label' => $action === 'deleted' ? $unActionWord : $actionWord,
                'subject_type' => MemberInteraction::class,
                'subject_id' => $model->id,
                'target_label' => $meta['title'] ?? ("#{$model->item_id}"),
                'category' => strtolower((string) $model->item_type),
                'detail' => 'Konten: '.ucfirst((string) $model->item_type),
                'status' => $action === 'deleted' ? 'dihapus' : ($model->action_type ?: 'save'),
                'url' => $action === 'deleted' ? null : ($meta['to'] ?? null),
                'meta' => ['item_type' => $model->item_type, 'item_id' => $model->item_id],
            ];
        }

        if ($model instanceof User) {
            return [
                'user_id' => $userId ?? $model->id,
                'user_name' => $userName !== 'Pengguna' ? $userName : (string) $model->name,
                'user_role' => $userRole,
                'type' => 'profil',
                'type_label' => 'Profil & Akun',
                'action' => $action,
                'action_label' => match ($action) {
                    'created' => 'mendaftarkan akun',
                    'deleted' => 'menghapus akun',
                    default => 'memperbarui profil akun',
                },
                'subject_type' => User::class,
                'subject_id' => $model->id,
                'target_label' => (string) ($model->name ?: $model->email),
                'category' => 'akun',
                'detail' => trim((string) $model->email).$changedText,
                'status' => $action === 'deleted' ? 'dihapus' : 'aktif',
                'url' => $action === 'deleted' ? null : '/anggota?tab=profil',
                'meta' => ! empty($changedFields) ? ['changed' => $changedFields] : null,
            ];
        }

        $genericMap = self::genericModelConfigs();
        $class = $model::class;
        if (! isset($genericMap[$class])) {
            return null;
        }

        $cfg = $genericMap[$class];
        $titleField = $cfg['title'] ?? 'title';
        $target = (string) ($model->getAttribute($titleField)
            ?: $model->getAttribute('name')
            ?: $model->getAttribute('title')
            ?: $model->getAttribute('key')
            ?: ($cfg['label'].' #'.$model->getKey()));

        $catField = $cfg['category_field'] ?? null;
        $category = $catField && $model->getAttribute($catField)
            ? strtolower((string) $model->getAttribute($catField))
            : ($cfg['category'] ?? $cfg['type']);

        $statusVal = $action === 'deleted'
            ? 'dihapus'
            : (string) ($model->getAttribute('status') ?: ($cfg['default_status'] ?? 'tercatat'));

        $verb = match ($action) {
            'created' => 'menambahkan '.$cfg['noun'],
            'deleted' => 'menghapus '.$cfg['noun'],
            default => 'memperbarui '.$cfg['noun'],
        };

        return [
            'user_id' => $userId,
            'user_name' => $userName,
            'user_role' => $userRole,
            'type' => $cfg['type'],
            'type_label' => $cfg['label'],
            'action' => $action,
            'action_label' => $verb,
            'subject_type' => $class,
            'subject_id' => $model->getKey(),
            'target_label' => Str::limit($target, 480, '...'),
            'category' => $category,
            'detail' => $cfg['label'].$changedText,
            'status' => $statusVal,
            'url' => $action === 'deleted' ? null : ($cfg['url'] ?? null),
            'meta' => ! empty($changedFields) ? ['changed' => $changedFields] : null,
        ];
    }

    /**
     * @return array{0: int|null, 1: string, 2: string}
     */
    private static function resolveActor(?Model $model): array
    {
        $authUser = Auth::user();
        if ($authUser) {
            $role = method_exists($authUser, 'getRoleNames')
                ? ($authUser->getRoleNames()->first() ?: 'member')
                : 'member';

            return [$authUser->id, (string) $authUser->name, (string) $role];
        }

        if ($model && $model->getAttribute('user_id')) {
            $uid = (int) $model->getAttribute('user_id');
            $u = User::with('roles:id,name')->find($uid);
            if ($u) {
                $role = $u->roles->first()?->name ?: 'member';

                return [$u->id, (string) $u->name, (string) $role];
            }

            return [$uid, 'Pengguna', 'member'];
        }

        return [null, 'Redaksi ISF', 'admin'];
    }

    private static function genericModelConfigs(): array
    {
        return [
            Tokoh::class => ['type' => 'sosok', 'label' => 'Sosok', 'noun' => 'profil sosok', 'title' => 'name', 'category_field' => 'role_category', 'url' => '/cms/tokoh'],
            KategoriLembaga::class => ['type' => 'sosok', 'label' => 'Kategori Sosok', 'noun' => 'kategori sosok', 'title' => 'name', 'category' => 'sosok', 'url' => '/cms/kategori-sosok'],
            SosokIssue::class => ['type' => 'sosok', 'label' => 'Isu & Sektor Terkait', 'noun' => 'isu & sektor sosok', 'title' => 'nama', 'category' => 'sosok', 'url' => '/cms/isu-sosok'],
            SosokPolicy::class => ['type' => 'sosok', 'label' => 'Kebijakan & Regulasi', 'noun' => 'kebijakan & regulasi sosok', 'title' => 'nama', 'category' => 'sosok', 'url' => '/cms/kebijakan-sosok'],
            Survey::class => ['type' => 'survei', 'label' => 'Survei CMS', 'noun' => 'survei', 'title' => 'title', 'category_field' => 'topic', 'url' => '/cms/survei'],
            Infographic::class => ['type' => 'infografik', 'label' => 'Infografik', 'noun' => 'infografik', 'title' => 'title', 'category_field' => 'category', 'url' => '/cms/infografik'],
            Banner::class => ['type' => 'banner', 'label' => 'Hero Banner', 'noun' => 'hero banner', 'title' => 'title', 'category' => 'beranda', 'url' => '/cms/banner'],
            Category::class => ['type' => 'kategori', 'label' => 'Kategori', 'noun' => 'kategori', 'title' => 'name', 'category_field' => 'slug', 'url' => '/cms/kategori'],
            Alert::class => ['type' => 'alert', 'label' => 'Alert', 'noun' => 'peringatan dini', 'title' => 'title', 'category_field' => 'priority', 'url' => '/cms/alert'],
            Briefing::class => ['type' => 'briefing', 'label' => 'Email Briefing', 'noun' => 'email briefing', 'title' => 'title', 'category' => 'briefing', 'url' => '/cms/email-briefing'],
            PolicyBrief::class => ['type' => 'kebijakan', 'label' => 'Policy Brief', 'noun' => 'policy brief', 'title' => 'title', 'category' => 'kebijakan', 'url' => '/cms/policy-brief'],
            PolicySector::class => ['type' => 'kebijakan', 'label' => 'Kategori Sektor', 'noun' => 'sektor kebijakan', 'title' => 'name', 'category' => 'kebijakan', 'url' => '/cms/kategori-sektor'],
            PolicyTracker::class => ['type' => 'kebijakan', 'label' => 'Monitoring Kebijakan', 'noun' => 'monitoring kebijakan', 'title' => 'title', 'category' => 'kebijakan', 'url' => '/cms/monitoring-kebijakan'],
            DatabasePeraturan::class => ['type' => 'kebijakan', 'label' => 'Database Peraturan', 'noun' => 'peraturan', 'title' => 'title', 'category' => 'kebijakan', 'url' => '/cms/database-peraturan'],
            LegalGlossary::class => ['type' => 'hukum', 'label' => 'Glosarium Hukum', 'noun' => 'istilah glosarium', 'title' => 'term', 'category' => 'hukum', 'url' => '/cms/glosarium-hukum'],
            LegalTerm::class => ['type' => 'hukum', 'label' => 'Istilah Hukum', 'noun' => 'istilah hukum', 'title' => 'term', 'category' => 'hukum', 'url' => '/cms/istilah-hukum'],
            CaseTimeline::class => ['type' => 'hukum', 'label' => 'Timeline Kasus', 'noun' => 'timeline kasus', 'title' => 'title', 'category' => 'hukum', 'url' => '/cms/timeline-kasus'],
            CaseEvent::class => ['type' => 'hukum', 'label' => 'Peristiwa Kasus', 'noun' => 'peristiwa kasus', 'title' => 'title', 'category' => 'hukum', 'url' => '/cms/timeline-kasus'],
            ParliamentSeat::class => ['type' => 'politik', 'label' => 'Kursi Parlemen', 'noun' => 'kursi parlemen', 'title' => 'party_name', 'category' => 'politik', 'url' => '/cms/kursi-parlemen'],
            Chart::class => ['type' => 'kebijakan', 'label' => 'Data Grafik', 'noun' => 'data grafik', 'title' => 'title', 'category' => 'kebijakan', 'url' => '/cms/data-grafik'],
            PublicQuote::class => ['type' => 'opini', 'label' => 'Kutipan Publik', 'noun' => 'kutipan publik', 'title' => 'author_name', 'category' => 'opini', 'url' => '/cms/kutipan-publik'],
            ReaderPoll::class => ['type' => 'opini', 'label' => 'Reader Poll', 'noun' => 'polling pembaca', 'title' => 'question', 'category' => 'opini', 'url' => '/cms/reader-poll'],
            Ad::class => ['type' => 'iklan', 'label' => 'Iklan', 'noun' => 'iklan', 'title' => 'title', 'category' => 'pengaturan', 'url' => '/cms/iklan'],
            Qris::class => ['type' => 'qris', 'label' => 'QRIS', 'noun' => 'QRIS', 'title' => 'title', 'category' => 'pengaturan', 'url' => '/cms/qris'],
            Setting::class => ['type' => 'pengaturan', 'label' => 'Pengaturan', 'noun' => 'pengaturan halaman', 'title' => 'key', 'category' => 'pengaturan', 'url' => '/cms/media-sorotan'],
        ];
    }
}
