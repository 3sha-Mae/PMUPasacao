<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TransactionResource;
use App\Models\FeeType;
use App\Models\Transaction;
use App\Services\DailyTransactionRevenue;
use App\Services\WeatherService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    use LogsAudit;

    private const AUDIT_FIELDS = ['stakeholder_id', 'transaction_date', 'or_number', 'status', 'remarks', 'total_amount', 'recorded_by'];


    public function index()
    {
        $query = Transaction::with(['stakeholder', 'items.feeType', 'recordedBy'])
            ->latest()
            ->orderByDesc('id');

        if ($orNumber = trim((string) request('or_number', ''))) {
            $query->where('or_number', 'like', "%{$orNumber}%");
        }

        if ($dateFrom = request('date_from')) {
            $query->whereDate('transaction_date', '>=', $dateFrom);
        }

        if ($dateTo = request('date_to')) {
            $query->whereDate('transaction_date', '<=', $dateTo);
        }

        if (request()->has('page')) {
            return TransactionResource::collection($query->paginate(request('per_page', 10)));
        }

        return TransactionResource::collection($query->get());
    }


    public function store(Request $request, DailyTransactionRevenue $revenue)
    {
        $data = $request->validate([
            'stakeholder_id' => 'nullable|exists:stakeholders,id',
            'transaction_date' => 'required|date',
            'or_number' => 'required|string|size:7|regex:/^\d{7}$/|unique:transactions,or_number',
            'status' => 'nullable|in:pending,completed,cancelled',
            'remarks' => 'nullable|string',
            'items' => 'nullable|array',
            'items.*.fee_type_id' => [
                'required_with:items', Rule::in(FeeType::query()->recordable()->pluck('id')->all()),
            ],
            'items.*.quantity' => 'nullable|integer|min:1',
        ], ['items.*.fee_type_id.in' => 'Select a fee available for transaction recording.']);

        $date = CarbonImmutable::parse($data['transaction_date'])->toDateString();
        app(WeatherService::class)->fetchForDate($date);

        $transaction = $revenue->write(function () use ($data, $date, $revenue) {
            validator($data, ['or_number' => Rule::unique('transactions')])->validate();
            $transaction = Transaction::create([
                'stakeholder_id' => $data['stakeholder_id'] ?? null,
                'transaction_date' => $date,
                'or_number' => $data['or_number'],
                'status' => $data['status'] ?? 'completed',
                'remarks' => $data['remarks'] ?? null,
                'total_amount' => 0,
                'recorded_by' => Auth::id(),
            ]);
            $this->replaceItems($transaction, $data['items'] ?? []);

            if ($transaction->status === 'completed') {
                $revenue->refresh([$date]);
            }

            $this->logAudit('create', 'transactions', $transaction->id, null, $this->modelToArray($transaction, self::AUDIT_FIELDS));

            return $transaction;
        });

        return $this->show($transaction);
    }

    public function show(Transaction $transaction)
    {
        return new TransactionResource(
            $transaction->load(['stakeholder', 'items.feeType', 'recordedBy'])
        );
    }

    public function update(Request $request, Transaction $transaction, DailyTransactionRevenue $revenue)
    {
        $data = $request->validate([
            'stakeholder_id' => 'nullable|exists:stakeholders,id',
            'transaction_date' => 'sometimes|required|date',
            'or_number' => 'sometimes|required|string|size:7|regex:/^\d{7}$/|unique:transactions,or_number,'.$transaction->id,
            'status' => 'nullable|in:pending,completed,cancelled',
            'remarks' => 'nullable|string',
            'items' => 'nullable|array',
            'items.*.fee_type_id' => 'required_with:items|exists:fee_types,id',
            'items.*.quantity' => 'nullable|integer|min:1',
        ]);

        if (isset($data['transaction_date'])) {
            $data['transaction_date'] = CarbonImmutable::parse($data['transaction_date'])->toDateString();
            if ($data['transaction_date'] !== $transaction->transaction_date->toDateString()) {
                app(WeatherService::class)->fetchForDate($data['transaction_date']);
            }
        }

        $transaction = $revenue->write(function () use ($data, $transaction, $revenue) {
            $transaction = $transaction->newQuery()->findOrFail($transaction->id);
            validator($data, ['or_number' => Rule::unique('transactions')->ignore($transaction->id)])->validate();
            $oldValues = $this->modelToArray($transaction, self::AUDIT_FIELDS);

            $transaction->update([
                'stakeholder_id' => $data['stakeholder_id'] ?? $transaction->stakeholder_id,
                'transaction_date' => $data['transaction_date'] ?? $transaction->transaction_date,
                'or_number' => $data['or_number'] ?? $transaction->or_number,
                'status' => $data['status'] ?? $transaction->status,
                'remarks' => $data['remarks'] ?? $transaction->remarks,
            ]);
            if (array_key_exists('items', $data)) {
                $this->replaceItems($transaction, $data['items'] ?? []);
            }

            $newDate = $transaction->transaction_date->toDateString();
            $newValues = $this->modelToArray($transaction, self::AUDIT_FIELDS);
            if ($oldValues['status'] !== $newValues['status']
                || $oldValues['transaction_date'] !== $newDate
                || $oldValues['total_amount'] !== $newValues['total_amount']) {
                $dates = [];
                if ($oldValues['status'] === 'completed') {
                    $dates[] = $oldValues['transaction_date'];
                }
                if ($transaction->status === 'completed') {
                    $dates[] = $newDate;
                }
                $revenue->refresh($dates);
            }

            $this->logAudit('update', 'transactions', $transaction->id, $oldValues, $newValues);

            return $transaction;
        });

        return $this->show($transaction);
    }

    private function replaceItems(Transaction $transaction, array $items): void
    {
        $historical = $transaction->items()->with('feeType')->get()
            ->filter(fn ($item) => !$item->feeType->isRecordable());
        $availableHistorical = $historical->countBy(fn ($item) => $item->fee_type_id.':'.$item->quantity);
        $feeTypes = FeeType::query()->whereIn('id', array_column($items, 'fee_type_id'))->get()->keyBy('id');
        $active = [];

        foreach ($items as $index => $item) {
            $fee = $feeTypes->get($item['fee_type_id']);
            $quantity = $item['quantity'] ?? 1;
            if (!$fee?->isRecordable()) {
                $key = $item['fee_type_id'].':'.$quantity;
                $remaining = $availableHistorical->get($key, 0);
                if ($remaining === 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.fee_type_id" => 'A retired fee can only be kept as originally recorded.',
                    ]);
                }
                $availableHistorical->put($key, $remaining - 1);
                continue;
            }

            $active[] = [
                'fee_type_id' => $fee->id,
                'quantity' => $quantity,
                'unit_price' => $fee->base_rate ?? 0,
                'subtotal' => (float) $fee->base_rate * $quantity,
            ];
        }

        $transaction->items()->whereNotIn('id', $historical->modelKeys())->delete();
        $transaction->items()->createMany($active);
        $total = $historical->sum('subtotal') + array_sum(array_column($active, 'subtotal'));
        $transaction->update(['total_amount' => $total]);
    }

    public function destroy(Transaction $transaction, DailyTransactionRevenue $revenue)
    {
        $revenue->write(function () use ($transaction, $revenue) {
            $transaction = $transaction->newQuery()->findOrFail($transaction->id);
            $this->logAudit('delete', 'transactions', $transaction->id, $this->modelToArray($transaction, self::AUDIT_FIELDS), null);
            $transaction->delete();

            if ($transaction->status === 'completed') {
                $revenue->refresh([$transaction->transaction_date->toDateString()]);
            }
        });

        return response()->noContent();
    }
}
