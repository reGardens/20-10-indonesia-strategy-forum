<?php

namespace App\Models\Isf;

use App\Models\Concerns\CleansUpLocalMedia;
use App\Models\Concerns\HasPublishStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * Infografik — Beranda "Infografik Terbaru" & /infografik/{slug}.
 */
class Infographic extends Model
{
    use CleansUpLocalMedia, HasPublishStatus;

    /** @var string[] */
    public static array $mediaUrlFields = ['image_url', 'thumbnail_url'];

    protected $table = 'isf_infographics';

    protected $fillable = [
        'slug',
        'title',
        'category',
        'published_at',
        'image_alt',
        'caption',
        'summary_body',
        'source_name',
        'data_period',
        'methodology_note',
        'credit_team',
        'curator_name',
        'visual_type',
        'issues',
        'related_article_ids',
        'related_tokoh_ids',
        'meta_title',
        'meta_description',
        'mockup_data',
        'image_url',
        'thumbnail_url',
        'status',
        'show_in_beranda',
        'beranda_order',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'date:Y-m-d',
            'issues' => 'array',
            'related_article_ids' => 'array',
            'related_tokoh_ids' => 'array',
            'mockup_data' => 'array',
            'show_in_beranda' => 'boolean',
            'beranda_order' => 'integer',
        ];
    }

    /**
     * Label kategori terstandarisasi agar "Kebijakan" tampil konsisten sebagai "Kebijakan Publik".
     */
    public function categoryLabel(): string
    {
        return match (strtolower(trim((string) $this->category))) {
            'politik' => 'Politik',
            'hukum', 'ruu' => 'Hukum',
            'kebijakan', 'ekonomi' => 'Kebijakan Publik',
            'opini', 'opini-publik' => 'Opini Publik',
            'survei' => 'Survei',
            default => (string) ($this->category ?: 'Infografik'),
        };
    }

    /**
     * Public URL of the infographic detail page (/infografik/{slug}); falls back to the list page.
     */
    public function publicUrl(): string
    {
        return $this->slug ? '/infografik/' . $this->slug : '/infografik';
    }
}
