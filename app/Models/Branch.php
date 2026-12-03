<?php

namespace App\Models;

use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A store (SUC-01..04). Never deleted: deactivating it (SUC-02) keeps its history.
 * Folio counters are only changed by the folio services, never by forms.
 */
class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    public const PAPER_WIDTHS = [58, 80];

    protected $fillable = [
        'code',
        'name',
        'address',
        'phone',
        'whatsapp',
        'opening_hours',
        'map_url',
        'latitude',
        'longitude',
        'manual_folio_series',
        'ticket_paper_width',
        'sort_order',
        'is_active',
        'show_on_website',
    ];

    protected function casts(): array
    {
        return [
            'opening_hours' => 'array',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'last_folio_number' => 'integer',
            'last_manual_folio_number' => 'integer',
            'ticket_paper_width' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'show_on_website' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * The folio code and manual series are frozen once a folio was issued
     * (SUC-01: "inmutable una vez que tenga ventas"). Every sale takes a regular
     * folio and every pad a manual range, so the counters tell it.
     */
    public function hasIssuedFolios(): bool
    {
        return $this->last_folio_number > 0 || $this->last_manual_folio_number > 0;
    }

    /**
     * @param  Builder<Branch>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<Branch>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }
}
