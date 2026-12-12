<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Time\ProjectExpenseRequest;
use App\Http\Resources\ProjectExpenseResource;
use App\Models\Project;
use App\Models\ProjectExpense;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Project expenses (BE-030, DEC-041 RC-3; docs/TIME_CONTRACT.md
 * section 8). Pass-through expenses are paid on the client's
 * behalf and billed back in RC-4; internal expenses only feed
 * profitability. Receipts live on the private disk and stream
 * through the authorized download endpoint. A billed expense is
 * locked against edits and deletion.
 */
class ProjectExpenseController extends Controller
{
    public function index(Request $request, Project $project): AnonymousResourceCollection
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $query = $project->expenses()->with('membership.user')
            ->when($request->filled('kind'),
                fn ($q) => $q->where('kind', $request->string('kind')))
            ->when($request->filled('category'),
                fn ($q) => $q->where('category', $request->string('category')));

        // Totals (base currency) cover the whole filtered set.
        $totals = [
            'pass_through_total' => $this->money((clone $query)
                ->where('kind', ProjectExpense::KIND_PASS_THROUGH)->sum('converted_amount')),
            'internal_total' => $this->money((clone $query)
                ->where('kind', ProjectExpense::KIND_INTERNAL)->sum('converted_amount')),
        ];

        $expenses = $query->orderByDesc('spent_on')->orderByDesc('id')
            ->paginate(min($request->integer('per_page', 15), 100));

        return ProjectExpenseResource::collection($expenses)
            ->additional(['totals' => $totals]);
    }

    public function store(ProjectExpenseRequest $request, Project $project): JsonResponse
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $data = $request->validated();
        $expense = new ProjectExpense([
            'project_id' => $project->id,
            'membership_id' => $request->user()->currentMembership()->id,
            'kind' => $data['kind'],
            'category' => $data['category'],
            'description' => $data['description'],
            'amount' => $data['amount'],
            'currency' => strtoupper($data['currency']),
            'converted_amount' => $data['converted_amount'] ?? $data['amount'],
            'markup_percent' => $data['markup_percent'] ?? 0,
            'spent_on' => $data['spent_on'],
        ]);

        if ($request->hasFile('receipt')) {
            $this->storeReceipt($request->file('receipt'), $project, $expense);
        }
        $expense->save();

        return ProjectExpenseResource::make($expense->load('membership.user'))
            ->response()->setStatusCode(201);
    }

    public function update(ProjectExpenseRequest $request, Project $project, int $expenseId): ProjectExpenseResource
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $expense = $project->expenses()->findOrFail($expenseId);
        $this->guardNotBilled($expense);

        $data = $request->validated();
        unset($data['receipt']);
        if (isset($data['currency'])) {
            $data['currency'] = strtoupper($data['currency']);
        }
        if (array_key_exists('converted_amount', $data) && $data['converted_amount'] === null) {
            $data['converted_amount'] = $data['amount'] ?? $expense->amount;
        }
        if (array_key_exists('markup_percent', $data) && $data['markup_percent'] === null) {
            $data['markup_percent'] = 0;
        }
        $expense->fill($data);

        if ($request->hasFile('receipt')) {
            $this->deleteReceiptFile($expense);
            $this->storeReceipt($request->file('receipt'), $project, $expense);
        }
        $expense->save();

        return ProjectExpenseResource::make($expense->load('membership.user'));
    }

    public function destroy(Request $request, Project $project, int $expenseId): Response
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $expense = $project->expenses()->findOrFail($expenseId);
        $this->guardNotBilled($expense);

        $this->deleteReceiptFile($expense);
        $expense->delete();

        return response()->noContent();
    }

    public function downloadReceipt(Request $request, Project $project, int $expenseId): StreamedResponse
    {
        abort_unless($project->isVisibleTo($request->user()), 404);

        $expense = $project->expenses()->findOrFail($expenseId);
        abort_if($expense->receipt_path === null, 404);

        return Storage::disk(config('portal.files.disk'))
            ->download($expense->receipt_path, $expense->receipt_original_name);
    }

    private function guardNotBilled(ProjectExpense $expense): void
    {
        if ($expense->isBilled()) {
            throw new ApiException('EXPENSE_BILLED_LOCKED', 422);
        }
    }

    private function storeReceipt(UploadedFile $file, Project $project, ProjectExpense $expense): void
    {
        $directory = 'agency-'.$project->agency_id.'/project-'.$project->id.'/expenses';
        $storedName = Str::uuid().'.'.strtolower($file->getClientOriginalExtension());

        $expense->receipt_path = Storage::disk(config('portal.files.disk'))
            ->putFileAs($directory, $file, $storedName);
        $expense->receipt_original_name = $file->getClientOriginalName();
        $expense->receipt_mime_type = $file->getMimeType();
        $expense->receipt_size_bytes = $file->getSize();
    }

    private function deleteReceiptFile(ProjectExpense $expense): void
    {
        if ($expense->receipt_path !== null) {
            Storage::disk(config('portal.files.disk'))->delete($expense->receipt_path);
        }
    }

    private function money(float|string $value): string
    {
        return number_format(round((float) $value, 2), 2, '.', '');
    }
}
