<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Jobs\StockFailedJob;
use App\Jobs\StockReservedJob;
use App\Models\Inventory;
use App\Models\StockReservation;
use Company\EventBus\Exceptions\AlreadyProcessed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StockService
{
    public const RESERVED = 'stock.reserved';

    public const RELEASED = 'stock.released';

    public const FAILED = 'stock.reservation_failed';

    public function __construct() {}

    public function getAll()
    {
        return Inventory::paginate();
    }

    public function getOne(int $id)
    {
        return Inventory::findOrFail($id);
    }

    public function available(int $productId): int
    {
        return (int) ($this->availabilityQuery($productId)->value('available') ?? 0);
    }

    public function reserve(array $data)
    {
        try {
            DB::transaction(function () use ($data) {
                foreach ($data['items'] as $item) {
                    $this->reserveItem($item, $data['order_id']);
                }
            });
        } catch (AlreadyProcessed $e) {
            throw $e;
        } catch (\Throwable $e) {
            dispatch(new StockFailedJob($data, $data['order_id'], self::FAILED));
            throw $e;
        }

        DB::afterCommit(function () use ($data) {
            dispatch(new StockReservedJob($data, self::RESERVED));
        });

    }

    public function reserveItem(array $data, $orderId)
    {
        $lock = Cache::lock("inventory:reserve:{$data['product_id']}", 10);

        if (! $lock->get()) {
            throw new \RuntimeException('Could not acquire lock');
        }

        try {
            $duplicate = StockReservation::where([
                'order_id' => $orderId,
                'product_id' => $data['product_id'],
            ])->exists();

            if ($duplicate) {
                throw new AlreadyProcessed("Order {$orderId} already processed");
            }

            $available = $this->availabilityQuery($data['product_id'])
                ->lockForUpdate()
                ->value('available') ?? 0;

            if ($available < $data['qty']) {
                throw new InsufficientStockException($data['qty']);
            }

            StockReservation::create([
                'product_id' => $data['product_id'],
                'qty' => $data['qty'],
                'order_id' => $orderId,
                'expires_at' => now()->addMinutes(15),
            ]);

        } catch (AlreadyProcessed $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw $e;
        } finally {
            $lock->release();
        }
    }

    public function deduct(array $data)
    {
        $orderId = $data['order_id'];

        DB::transaction(function () use ($orderId) {
            $reservations = StockReservation::where('order_id', $orderId)
                ->whereIn('status', ['ACTIVE', 'EXPIRED'])
                ->lockForUpdate()
                ->get();

            if ($reservations->isEmpty()) {
                throw new AlreadyProcessed("Order {$orderId} already deducted");
            }

            foreach ($reservations as $reservation) {
                $affected = Inventory::where('product_id', $reservation->product_id)
                    ->where('qty', '>=', $reservation->qty)
                    ->lockForUpdate()
                    ->decrement('qty', $reservation->qty);

                if ($affected === 0) {
                    throw new InsufficientStockException($reservation->qty);
                }
            }

            StockReservation::whereIn('id', $reservations->pluck('id'))
                ->update(['status' => 'DEDUCTED']);
        });
    }

    public function release(array $data)
    {
        $orderId = $data['order_id'];

        DB::transaction(function () use ($orderId) {
            $reservations = StockReservation::where('order_id', $orderId)
                ->whereIn('status', ['ACTIVE', 'EXPIRED'])
                ->lockForUpdate()
                ->get();

            if ($reservations->isEmpty()) {
                throw new AlreadyProcessed("Order {$orderId} already released");
            }

            StockReservation::whereIn('id', $reservations->pluck('id'))
                ->update(['status' => 'RELEASED']);
        });
    }

    public function create(array $array)
    {
        return Inventory::create($array);
    }

    public function update(int $id, array $data)
    {
        $inventory = Inventory::findOrFail($id);
        $inventory->update($data);

        return $inventory;
    }

    private function availabilityQuery(int $productId)
    {
        return Inventory::where('product_id', $productId)
            ->selectRaw('COALESCE(qty, 0) - COALESCE((
                            SELECT SUM(qty)
                            FROM stock_reservations
                            WHERE product_id = ?
                            AND status = \'ACTIVE\'
                            AND expires_at >= ?
                            ), 0) as available', [$productId, now()]);
    }
}
