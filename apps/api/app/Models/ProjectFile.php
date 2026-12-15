<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAgency;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A file shared on a project between the agency and the client
 * (docs/PORTAL_CONTRACT.md section 2.2, DEC-028). The physical file
 * lives on the private `local` disk; `stored_path` is internal only
 * and never appears in an API response — downloads always stream
 * through an authorized endpoint.
 */
class ProjectFile extends Model
{
    use BelongsToAgency, HasFactory, SoftDeletes;

    public const UPLOADER_STAFF = 'staff';

    public const UPLOADER_CLIENT = 'client';

    protected $fillable = [
        'agency_id', 'project_id', 'uploaded_by', 'uploader_kind',
        'original_name', 'stored_path', 'mime_type', 'size_bytes',
        'client_visible', 'download_locked', 'version_group_id', 'version_number',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'client_visible' => 'boolean',
            'download_locked' => 'boolean',
            'version_group_id' => 'integer',
            'version_number' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** Comments pinned to this concrete version (AP-3, DEC-042). */
    public function comments(): HasMany
    {
        return $this->hasMany(PortalComment::class, 'file_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Group id shared by every version; legacy rows group to themselves. */
    public function versionGroupId(): int
    {
        return $this->version_group_id ?? $this->id;
    }

    /** All surviving versions of this file, newest first. */
    public function versions(): HasMany
    {
        return $this->hasMany(self::class, 'version_group_id', 'version_group_id')
            ->orderByDesc('version_number');
    }

    /** The current version is the highest surviving version_number. */
    public function isCurrentVersion(): bool
    {
        return ! self::query()
            ->where('version_group_id', $this->versionGroupId())
            ->where('version_number', '>', $this->version_number ?? 1)
            ->exists();
    }

    /**
     * Only the current version of each group (AP-1, DEC-042): file
     * lists show one row per logical file; older versions live in
     * the version history endpoints.
     */
    public function scopeCurrentVersions(Builder $query, bool $clientVisibleOnly = false): Builder
    {
        // Raw subquery on the same tenant table: agency_id is
        // matched column-to-column, so it can never widen scope
        // beyond the outer BelongsToAgency-scoped query.
        return $query->whereNotExists(function ($sub) use ($clientVisibleOnly) {
            $sub->select(DB::raw(1))
                ->from('project_files as newer')
                ->whereColumn('newer.agency_id', 'project_files.agency_id')
                ->whereColumn('newer.version_group_id', 'project_files.version_group_id')
                ->whereColumn('newer.version_number', '>', 'project_files.version_number')
                ->whereNull('newer.deleted_at')
                // Portal lists: a hidden newer version must not
                // suppress the latest version the client may see.
                ->when($clientVisibleOnly, fn ($q) => $q
                    ->where('newer.client_visible', true));
        });
    }

    /**
     * Whether a Portal account may see (and download) this file.
     * `client_visible` is the sole gate (FIX-091): staff hiding a
     * file hides it from the client even when the client uploaded
     * it — the Workspace "hidden on Portal" chip must never lie.
     * Client uploads start visible, so nothing changes until staff
     * deliberately hide the file.
     */
    public function isVisibleToClient(): bool
    {
        return (bool) $this->client_visible;
    }
}
