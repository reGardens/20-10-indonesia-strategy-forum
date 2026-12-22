<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Controllers\Controller;
use App\Models\Isf\Article;
use App\Models\Isf\CaseTimeline;
use App\Models\Isf\Category;
use App\Models\Isf\Infographic;
use App\Models\Isf\KategoriLembaga;
use App\Models\Isf\LegalGlossary;
use App\Models\Isf\LegalTerm;
use App\Models\Isf\Letter;
use App\Models\Isf\PolicyBrief;
use App\Models\Isf\PolicySector;
use App\Models\Isf\PolicyTracker;
use App\Models\Isf\ReaderPoll;
use App\Models\Isf\SosokIssue;
use App\Models\Isf\SosokPolicy;
use App\Models\Isf\Survey;
use App\Models\Isf\Tag;
use App\Models\Isf\Tokoh;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Validasi real-time ketersediaan slug untuk seluruh modul CMS yang memiliki field slug.
 */
class SlugCheckController extends Controller
{
    /** @var array<string, class-string<\Illuminate\Database\Eloquent\Model>> */
    private const MODULE_MODELS = [
        'artikel' => Article::class,
        'kategori' => Category::class,
        'tokoh' => Tokoh::class,
        'infografik' => Infographic::class,
        'survei' => Survey::class,
        'tags' => Tag::class,
        'kategori-sosok' => KategoriLembaga::class,
        'kategori-lembaga' => KategoriLembaga::class,
        'isu-sosok' => SosokIssue::class,
        'kebijakan-sosok' => SosokPolicy::class,
        'kategori-sektor' => PolicySector::class,
        'glosarium-hukum' => LegalGlossary::class,
        'istilah-hukum' => LegalTerm::class,
        'timeline-kasus' => CaseTimeline::class,
        'policy-brief' => PolicyBrief::class,
        'monitoring-kebijakan' => PolicyTracker::class,
        'reader-poll' => ReaderPoll::class,
        'surat-pembaca' => Letter::class,
    ];

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module' => ['required', 'string', 'in:' . implode(',', array_keys(self::MODULE_MODELS))],
            'slug' => ['required', 'string', 'max:255'],
            'exclude_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $slug = strtolower(trim($validated['slug']));
        if ($slug === '') {
            return response()->json([
                'available' => true,
                'exists' => false,
                'slug' => $slug,
            ]);
        }

        $modelClass = self::MODULE_MODELS[$validated['module']];
        $query = $modelClass::query()->where('slug', $slug);
        if (! empty($validated['exclude_id'])) {
            $query->where('id', '!=', (int) $validated['exclude_id']);
        }

        $exists = $query->exists();

        return response()->json([
            'available' => ! $exists,
            'exists' => $exists,
            'slug' => $slug,
            'message' => $exists
                ? 'Slug ini sudah dipakai oleh data lain. Silakan ubah agar tetap unik.'
                : '',
        ]);
    }
}
