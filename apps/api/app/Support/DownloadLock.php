<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\Project;
use App\Models\ProjectFile;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Payment download lock state (AP-4, DEC-042, BE-036).
 *
 * Staff arm the lock per logical file (`download_locked` on every
 * version row). The lock only bites the Portal client, and only
 * while the project still owes money: an invoice counts as
 * outstanding when it has been issued (stored status `sent`, which
 * also covers derived-overdue) and its balance due is still
 * positive, so partial payments keep the lock closed. Draft and
 * cancelled invoices never count; a project with no outstanding
 * invoice — including one with no invoices at all — leaves the
 * file downloadable, so arming the lock before invoicing is safe
 * and the file opens by itself the moment the last balance clears.
 * Issuing a new invoice afterwards closes an armed lock again,
 * because the state is derived at read time, never stored.
 *
 * Manual unlock is staff switching the flag off; that action is
 * audited by the caller (WorkspaceAudit), this class only reads.
 */
class DownloadLock
{
    public const REASON_NOT_LOCKED = 'not_locked';

    public const REASON_OUTSTANDING = 'outstanding_invoices';

    public const REASON_PAYMENT_COMPLETE = 'payment_complete';

    public const REASON_NO_OUTSTANDING = 'no_outstanding_invoices';

    /**
     * Issued project invoices whose balance is still positive.
     *
     * @return Collection<int, Invoice>
     */
    public static function outstandingInvoices(Project $project, ?Request $request = null): Collection
    {
        $cacheKey = "download_lock_outstanding_{$project->id}";
        if ($request?->attributes->has($cacheKey)) {
            return $request->attributes->get($cacheKey);
        }

        $outstanding = $project->invoices()
            ->where('status', Invoice::STATUS_SENT)
            ->withSum('payments', 'amount')
            ->orderBy('due_date')->orderBy('id')
            ->get()
            ->filter(fn (Invoice $invoice) => $invoice->balanceDue() > 0)
            ->values();

        $request?->attributes->set($cacheKey, $outstanding);

        return $outstanding;
    }

    /**
     * Lock state for one file version, shared by both surfaces'
     * payloads and by the Portal download gate.
     *
     * @return array{armed: bool, effective_locked: bool, reason: string,
     *     outstanding_invoices: array<int, array<string, mixed>>}
     */
    public static function state(ProjectFile $file, ?Request $request = null): array
    {
        $armed = (bool) $file->download_locked;

        // The lock guards agency deliverables; a file the client
        // uploaded is always theirs to take back.
        if (! $armed || $file->uploader_kind !== ProjectFile::UPLOADER_STAFF) {
            return [
                'armed' => $armed,
                'effective_locked' => false,
                'reason' => self::REASON_NOT_LOCKED,
                'outstanding_invoices' => [],
            ];
        }

        $project = $file->project;
        $outstanding = self::outstandingInvoices($project, $request);

        if ($outstanding->isNotEmpty()) {
            return [
                'armed' => true,
                'effective_locked' => true,
                'reason' => self::REASON_OUTSTANDING,
                'outstanding_invoices' => $outstanding
                    ->map(fn (Invoice $invoice) => [
                        'id' => $invoice->id,
                        'number' => $invoice->number,
                        'balance_due' => $invoice->balanceDue(),
                        'currency' => $project->agency?->base_currency,
                        'due_date' => $invoice->due_date?->toDateString(),
                    ])
                    ->all(),
            ];
        }

        $everPaid = $project->invoices()
            ->where('status', Invoice::STATUS_PAID)
            ->exists();

        return [
            'armed' => true,
            'effective_locked' => false,
            'reason' => $everPaid ? self::REASON_PAYMENT_COMPLETE : self::REASON_NO_OUTSTANDING,
            'outstanding_invoices' => [],
        ];
    }
}
