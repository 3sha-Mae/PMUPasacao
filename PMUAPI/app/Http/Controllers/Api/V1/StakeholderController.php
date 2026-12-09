<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\StakeholderResource;
use App\Models\Stakeholder;
use App\Models\StakeholderType;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class StakeholderController extends Controller
{
    use LogsAudit;

    public function index(Request $request)
    {
        $query = $this->filteredStakeholders($this->filters($request));

        if ($request->has('page')) {
            return StakeholderResource::collection($query->paginate($request->integer('per_page', 10)));
        }

        return StakeholderResource::collection($query->get());
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'stakeholder_type_id' => 'nullable|integer|min:1',
            'search' => 'nullable|string|max:255',
        ]);
    }

    private function filteredStakeholders(array $filters): Builder
    {
        $query = Stakeholder::with('stakeholderType')->orderBy('id');

        if (isset($filters['stakeholder_type_id'])) {
            $query->where('stakeholder_type_id', $filters['stakeholder_type_id']);
        }

        $search = $filters['search'] ?? '';
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('official_receipt', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    public function exportPdf(Request $request)
    {
        $filters = $this->filters($request);
        $exportedAt = now('Asia/Manila');
        $stakeholders = $this->filteredStakeholders($filters)->get();
        $typeLabel = isset($filters['stakeholder_type_id'])
            ? StakeholderType::find($filters['stakeholder_type_id'])?->name ?? 'Selected stakeholder type'
            : 'All stakeholder types';

        $pdf = Pdf::loadView('reports.stakeholder-directory', [
            'stakeholders' => $stakeholders,
            'exportedAt' => $exportedAt,
            'typeLabel' => $typeLabel,
            'search' => $filters['search'] ?? '',
        ])->setPaper('a4', 'landscape')->setOptions([
            'fontDir' => storage_path('app'),
            'fontCache' => storage_path('app'),
            'isFontSubsettingEnabled' => true,
        ], true);

        $pdf->render();
        $pdf->getDomPDF()->getCanvas()->page_script(function ($page, $count, $canvas, $fonts) {
            $right = $canvas->get_width() - 34;
            $bottom = $canvas->get_height() - 33;
            $ink = [0.09, 0.22, 0.36];
            $size = 9;
            $font = $fonts->getFont('poppins', 'normal') ?? $fonts->getFont('DejaVu Sans');
            $label = "Page {$page} of {$count}";
            $canvas->line(34, $bottom - 7, $right, $bottom - 7, $ink, 0.6);
            $canvas->text(34, $bottom, 'PMU Pasacao', $font, $size, $ink);
            $canvas->text($right - $fonts->getTextWidth($label, $font, $size), $bottom, $label, $font, $size, $ink);
        });

        return $pdf->download('stakeholders_'.$exportedAt->toDateString().'.pdf');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string',
            'official_receipt' => 'required|string|size:7|regex:/^\d{7}$/|unique:stakeholders,official_receipt',
            'stakeholder_type_id' => 'nullable|exists:stakeholder_types,id',
            'status' => 'nullable|in:active,inactive',
        ]);

        $stakeholder = Stakeholder::create($data);

        $this->logAudit('create', 'stakeholders', $stakeholder->id, null, $this->modelToArray($stakeholder, ['name', 'official_receipt', 'stakeholder_type_id', 'status']));

        return new StakeholderResource($stakeholder);
    }

    public function show(Stakeholder $stakeholder)
    {
        return new StakeholderResource($stakeholder->load('stakeholderType'));
    }

    public function update(Request $request, Stakeholder $stakeholder)
    {
        $data = $request->validate([
            'name' => 'sometimes|required|string',
            'official_receipt' => 'sometimes|required|string|size:7|regex:/^\d{7}$/|unique:stakeholders,official_receipt,'.$stakeholder->id,
            'stakeholder_type_id' => 'nullable|exists:stakeholder_types,id',
            'status' => 'nullable|in:active,inactive',
        ]);

        $oldValues = $this->modelToArray($stakeholder, ['name', 'official_receipt', 'stakeholder_type_id', 'status']);

        $stakeholder->update($data);

        $this->logAudit('update', 'stakeholders', $stakeholder->id, $oldValues, $this->modelToArray($stakeholder, ['name', 'official_receipt', 'stakeholder_type_id', 'status']));

        return new StakeholderResource($stakeholder->load('stakeholderType'));
    }

    public function destroy(Stakeholder $stakeholder)
    {
        $this->logAudit('delete', 'stakeholders', $stakeholder->id, $this->modelToArray($stakeholder, ['name', 'official_receipt', 'stakeholder_type_id', 'status']), null);

        $stakeholder->delete();

        return response()->noContent();
    }

    public function checkOrAvailability(Request $request)
    {
        $orNumber = $request->query('or_number');
        $excludeType = $request->query('exclude_type');
        $excludeId = $request->query('exclude_id');

        if (!$orNumber) {
            return response()->json(['available' => true]);
        }

        $stakeholderQuery = Stakeholder::where('official_receipt', $orNumber);
        $transactionQuery = \App\Models\Transaction::where('or_number', $orNumber);

        if ($excludeType === 'stakeholder' && $excludeId) {
            $stakeholderQuery->where('id', '!=', $excludeId);
        }
        if ($excludeType === 'transaction' && $excludeId) {
            $transactionQuery->where('id', '!=', $excludeId);
        }

        $stakeholder = $stakeholderQuery->first();
        $transaction = $transactionQuery->first();

        if ($stakeholder) {
            return response()->json([
                'available' => false,
                'conflict' => [
                    'type' => 'stakeholder',
                    'id' => $stakeholder->id,
                    'name' => $stakeholder->name,
                ],
            ]);
        }

        if ($transaction) {
            return response()->json([
                'available' => false,
                'conflict' => [
                    'type' => 'transaction',
                    'id' => $transaction->id,
                    'name' => $transaction->stakeholder?->name ?? 'Transaction #' . $transaction->id,
                ],
            ]);
        }

        return response()->json(['available' => true]);
    }
}
