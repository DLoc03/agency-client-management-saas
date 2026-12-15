<?php

namespace App\Http\Resources;

use App\Support\DownloadLock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A shared project file (docs/PORTAL_CONTRACT.md section 2.2).
 * Metadata only — `stored_path` is internal and never exposed; the
 * file itself is fetched through the download endpoints.
 */
class ProjectFileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'uploader_kind' => $this->uploader_kind,
            'uploaded_by' => $this->whenLoaded('uploader', fn () => $this->uploader ? [
                'id' => $this->uploader->id,
                'name' => $this->uploader->name,
            ] : null),
            'client_visible' => (bool) $this->client_visible,
            // AP-4 (DEC-042): armed flag + derived effective state
            // with the reason and the invoices still owed, so both
            // surfaces can explain the lock without guessing.
            'download_locked' => (bool) $this->download_locked,
            'download_lock' => DownloadLock::state($this->resource, $request),
            'comments_count' => (int) ($this->comments_count ?? 0),
            'version_group_id' => $this->version_group_id ?? $this->id,
            'version_number' => (int) ($this->version_number ?? 1),
            'is_current_version' => $this->is_current_version ?? $this->resource->isCurrentVersion(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
