<?php

namespace App\Http\Resources;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\Project;
use Illuminate\Http\Request;

/**
 * Deep agency detail for the Platform Console (BE-024, SA-2,
 * DEC-040 D6; docs/PLATFORM_CONTRACT.md §5.2). Extends the base
 * agency resource (identity, lock state, four counters) with the
 * operations summary the console needs: the current Owner, staff
 * and client memberships, recent projects/invoices (safe display
 * fields only — never tenant business content), brand status and
 * payment-configuration status.
 *
 * The controller attaches the gathered data as model attributes
 * (`detailOwner`, `detailStaffMembers`, `detailClientMemberships`,
 * `detailRecentProjects`, `detailRecentInvoices`,
 * `detailLockedByUser`), mirroring the `counters` pattern.
 *
 * `locked_by` here is the resolved platform account
 * `{id, name, email}` (name/email null when the account no longer
 * exists — the column carries no FK), while list/overview keep the
 * raw platform account id. `logo_path` / `payment_qr_path` and the
 * bank account number are never serialized: only configured-or-not
 * status crosses this surface.
 */
class PlatformAgencyDetailResource extends PlatformAgencyResource
{
    public function toArray(Request $request): array
    {
        $lockedByUser = $this->detailLockedByUser ?? null;

        return array_merge(parent::toArray($request), [
            'locked_by' => $this->locked_by === null ? null : [
                'id' => $this->locked_by,
                'name' => $lockedByUser?->name,
                'email' => $lockedByUser?->email,
            ],
            'owner' => $this->detailOwner ?? null,
            'staff_members' => collect($this->detailStaffMembers ?? [])
                ->map(fn (Membership $membership) => [
                    'membership_id' => $membership->id,
                    'user_id' => $membership->user_id,
                    'name' => $membership->user?->name,
                    'email' => $membership->user?->email,
                    'roles' => $membership->roleKeys(),
                    'is_active' => (bool) $membership->is_active,
                    'last_login_at' => $membership->user?->last_login_at?->toISOString(),
                ])
                ->values()
                ->all(),
            'client_memberships' => collect($this->detailClientMemberships ?? [])
                ->map(fn (Membership $membership) => [
                    'membership_id' => $membership->id,
                    'user_id' => $membership->user_id,
                    'name' => $membership->user?->name,
                    'email' => $membership->user?->email,
                    'client' => $this->clientSummary($membership->client),
                    'is_active' => (bool) $membership->is_active,
                    'last_login_at' => $membership->user?->last_login_at?->toISOString(),
                ])
                ->values()
                ->all(),
            'recent_projects' => collect($this->detailRecentProjects ?? [])
                ->map(fn (Project $project) => [
                    'id' => $project->id,
                    'name' => $project->name,
                    'status' => $project->status,
                    'client' => $this->clientSummary($project->client),
                    'start_date' => $project->start_date?->toDateString(),
                    'due_date' => $project->due_date?->toDateString(),
                    'created_at' => $project->created_at?->toISOString(),
                ])
                ->values()
                ->all(),
            'recent_invoices' => collect($this->detailRecentInvoices ?? [])
                ->map(fn (Invoice $invoice) => [
                    'id' => $invoice->id,
                    'number' => $invoice->number,
                    'status' => $invoice->status,
                    'total' => $invoice->total,
                    'currency' => $this->base_currency,
                    'client' => $this->clientSummary($invoice->client),
                    'issue_date' => $invoice->issue_date?->toDateString(),
                    'due_date' => $invoice->due_date?->toDateString(),
                    'paid_at' => $invoice->paid_at?->toISOString(),
                    'created_at' => $invoice->created_at?->toISOString(),
                ])
                ->values()
                ->all(),
            'brand' => [
                'brand_color' => $this->brand_color,
                'has_logo' => ! empty($this->logo_path),
            ],
            'payment' => [
                'details_configured' => ! empty($this->bank_account_number),
                'qr_configured' => ! empty($this->payment_qr_path),
            ],
        ]);
    }

    /** @return array{id: int, name: string}|null */
    private function clientSummary(?Client $client): ?array
    {
        return $client === null ? null : [
            'id' => $client->id,
            'name' => $client->name,
        ];
    }
}
