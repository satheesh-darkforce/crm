<?php

namespace backend\components;

use backend\models\Invoice;
use backend\models\InvoiceDetails;
use backend\models\Product;
use backend\models\StockMovement;
use Yii;
use yii\db\Expression;

/**
 * Stock of catalogue products (goods only — services have no stock).
 *
 *  - On hand   Product::stock_qty. Changed only through move(), which locks the
 *              product row and writes a StockMovement (the history) with the
 *              balance after the change.
 *  - Reserved  quantity on confirmed, active invoices not yet dispatched.
 *  - Available on hand − reserved: what can still be promised to new orders.
 *
 * Stock goes down only when an invoice is marked dispatched (dispatch()), and
 * comes back if that dispatch is undone (undoDispatch()). Quotations never
 * change stock; they only show availability.
 *
 * Quantities are kept in the product's own unit. Invoice and quotation lines
 * in another unit of the same kind are converted (Product::convertQty():
 * Gram/Ton → Kg, Cm/Ft/Rft → Mtr, Sq.m → Sq.ft, Nos ⇄ Piece); lines in a
 * unit of another kind (Box on a Nos product) cannot be dispatched.
 */
class Stock
{
    private static ?int $lowCount = null;

    /** Whether the item keeps stock (products yes, services no). */
    public static function tracks(Product $p): bool
    {
        return !$p->isService();
    }

    /**
     * Changes a product's stock and records it in the history.
     *
     * @param float $change   + adds, - removes
     * @param array $ref      ['type' => 'invoice', 'id' => 12, 'no' => 'GD/26-27/004']
     * @return float          the new quantity on hand
     */
    public static function move(int $productId, int $type, float $change, array $ref = [], ?string $note = null): float
    {
        $db  = Yii::$app->db;
        $own = $db->getTransaction() === null ? $db->beginTransaction() : null;
        try {
            // Lock the row so two saves at the same moment cannot lose an update.
            $current = $db->createCommand('SELECT stock_qty FROM ' . Product::tableName() . ' WHERE id = :id FOR UPDATE', [':id' => $productId])->queryScalar();
            if ($current === false) {
                throw new \RuntimeException('Product #' . $productId . ' not found.');
            }
            $balance = round((float)$current + $change, 3);
            $db->createCommand()->update(Product::tableName(), ['stock_qty' => $balance], ['id' => $productId])->execute();

            $m = new StockMovement([
                'product_id'    => $productId,
                'movement_type' => $type,
                'qty_change'    => round($change, 3),
                'balance_after' => $balance,
                'ref_type'      => $ref['type'] ?? null,
                'ref_id'        => $ref['id'] ?? null,
                'ref_no'        => isset($ref['no']) ? mb_substr((string)$ref['no'], 0, 60) : null,
                'note'          => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null,
                'created_by'    => Yii::$app->has('user') && !Yii::$app->user->isGuest ? (int)Yii::$app->user->id : null,
                'created_at'    => date('Y-m-d H:i:s'),
            ]);
            $m->save(false);
            $own?->commit();
            self::$lowCount = null;
            return $balance;
        } catch (\Throwable $e) {
            $own?->rollBack();
            throw $e;
        }
    }

    /**
     * Quantity reserved on confirmed, active invoices that are not dispatched yet,
     * in each product's own unit (a 500 Gram line on a Kg product counts 0.5).
     * Lines whose unit cannot be converted are left out (dispatch flags them).
     *
     * @param int[]|null $productIds  null = every product
     * @param int|null   $exceptInvoice  leave this invoice out (it is the one being dispatched)
     * @return array<int, float>  product_id => quantity
     */
    public static function reserved(?array $productIds = null, ?int $exceptInvoice = null): array
    {
        $q = InvoiceDetails::find()->alias('d')
            ->select(['d.product_id', 'd.unit', 'p.units', 'qty' => new Expression('SUM(d.quantity)')])
            ->innerJoin(Invoice::tableName() . ' i', 'i.id = d.invoice_id')
            ->innerJoin(Product::tableName() . ' p', 'p.id = d.product_id')
            ->where(['i.status' => 1, 'i.invoice_status' => 1, 'i.dispatch_status' => 0, 'd.status' => 1])
            ->andWhere(['!=', 'p.item_type', Product::TYPE_SERVICE])
            ->groupBy(['d.product_id', 'd.unit', 'p.units']);
        if ($productIds !== null) {
            $q->andWhere(['d.product_id' => $productIds ?: [0]]);
        }
        if ($exceptInvoice) {
            $q->andWhere(['!=', 'i.id', $exceptInvoice]);
        }
        $out = [];
        foreach ($q->asArray()->all() as $r) {
            $qty = Product::convertQty((float)$r['qty'], $r['unit'], $r['units']);
            if ($qty !== null) {
                $out[(int)$r['product_id']] = round(($out[(int)$r['product_id']] ?? 0) + $qty, 3);
            }
        }
        return $out;
    }
    /**
     * Stock state for lists and pickers.
     * @return array{0: string, 1: string, 2: string}  [key, label, tone]  key = out | low | ok | none
     */
    public static function state(Product $p): array
    {
        if (!self::tracks($p)) {
            return ['none', 'Service', 'secondary'];
        }
        $qty = (float)$p->stock_qty;
        if ($qty <= 0) {
            return ['out', 'Out of stock', 'danger'];
        }
        if ($p->min_stock !== null && $p->min_stock !== '' && $qty <= (float)$p->min_stock) {
            return ['low', 'Low stock', 'warning'];
        }
        return ['ok', 'In stock', 'success'];
    }

    /** Active products at or below their minimum stock level. */
    public static function lowStockQuery(): \yii\db\ActiveQuery
    {
        return Product::find()->where(['status' => 1, 'is_active' => 1])
            ->andWhere(['!=', 'item_type', Product::TYPE_SERVICE])
            ->andWhere(['not', ['min_stock' => null]])
            ->andWhere('stock_qty <= min_stock');
    }

    /** Count for the sidebar / dashboard alert (once per request). */
    public static function lowStockCount(): int
    {
        return self::$lowCount ??= (int)self::lowStockQuery()->count();
    }

    /** "12.5" / "3" — quantity without trailing zeros. */
    public static function fmt($v): string
    {
        $s = rtrim(rtrim(number_format((float)$v, 3, '.', ''), '0'), '.');
        return $s === '-0' ? '0' : $s;
    }

    /** "2.5 Kg", "40 Nos", "12.75 Sq.ft" — quantity with its unit. */
    public static function fmtUnit($v, ?string $unit): string
    {
        return self::fmt($v) . ($unit ? ' ' . $unit : '');
    }

    /**
     * The product's unit changed within its kind (Kg → Gram, Sq.m → Sq.ft):
     * stock on hand — and the alert level unless a new one was typed — are
     * converted, and the change is written to the history.
     */
    public static function changeUnit(Product $p, string $from, string $to, bool $convertMin): void
    {
        $db  = Yii::$app->db;
        $own = $db->getTransaction() === null ? $db->beginTransaction() : null;
        try {
            $cur = (float)$db->createCommand('SELECT stock_qty FROM ' . Product::tableName() . ' WHERE id = :id FOR UPDATE', [':id' => $p->id])->queryScalar();
            $new = Product::convertQty($cur, $from, $to) ?? $cur;
            $set = ['stock_qty' => $new];
            if ($convertMin && $p->min_stock !== null && $p->min_stock !== '') {
                $set['min_stock'] = Product::convertQty((float)$p->min_stock, $from, $to);
            }
            $db->createCommand()->update(Product::tableName(), $set, ['id' => $p->id])->execute();
            $p->setAttributes($set, false);
            $p->setOldAttributes(array_merge($p->getOldAttributes(), $set));
            if (abs($cur) >= 0.0005) {
                (new StockMovement([
                    'product_id'    => (int)$p->id,
                    'movement_type' => StockMovement::TYPE_UNIT,
                    'qty_change'    => 0,
                    'balance_after' => $new,
                    'note'          => 'Unit changed from ' . $from . ' to ' . $to . ': ' . self::fmtUnit($cur, $from) . ' = ' . self::fmtUnit($new, $to),
                    'created_by'    => Yii::$app->has('user') && !Yii::$app->user->isGuest ? (int)Yii::$app->user->id : null,
                    'created_at'    => date('Y-m-d H:i:s'),
                ]))->save(false);
            }
            $own?->commit();
            self::$lowCount = null;
        } catch (\Throwable $e) {
            $own?->rollBack();
            throw $e;
        }
    }
    // ─── Invoices ───────────────────────────────────────────────────────────

    /**
     * Stock lines of an invoice: catalogue goods only, one entry per product, with
     * the quantity converted to the product's unit ("qty"). Lines in a unit that
     * cannot be converted (Box on a Nos product, Mtr on a Sq.ft product) are listed
     * in "bad" and block dispatch.
     *
     * @return array<int, array{product: Product, qty: float, units: string[], entered: string[], bad: string[]}>
     */
    public static function invoiceLines(Invoice $invoice): array
    {
        $rows = InvoiceDetails::find()->where(['invoice_id' => $invoice->id, 'status' => 1])
            ->andWhere(['not', ['product_id' => null]])->all();
        $products = Product::find()->where(['id' => array_map(fn($r) => (int)$r->product_id, $rows) ?: [0]])->indexBy('id')->all();
        $out = [];
        foreach ($rows as $r) {
            $p = $products[(int)$r->product_id] ?? null;
            if (!$p || !self::tracks($p)) {
                continue;
            }
            $id = (int)$p->id;
            $out[$id] ??= ['product' => $p, 'qty' => 0.0, 'units' => [], 'entered' => [], 'bad' => []];
            $unit = Product::normaliseUnit($r->unit) ?: $p->units;
            $qty  = Product::convertQty((float)$r->quantity, $unit, $p->units);
            if ($qty === null) {
                $out[$id]['bad'][] = self::fmtUnit($r->quantity, $unit);
                continue;
            }
            $out[$id]['qty'] = round($out[$id]['qty'] + $qty, 3);
            $out[$id]['units'][$unit] = $unit;
            if ($unit !== $p->units) {
                $out[$id]['entered'][] = self::fmtUnit($r->quantity, $unit);
            }
        }
        return $out;
    }
    /** Invoice states in which goods may be dispatched. */
    public static function canDispatch(Invoice $invoice): bool
    {
        return (int)$invoice->status === 1 && (int)$invoice->invoice_status === 1 && !(int)$invoice->dispatch_status;
    }

    /**
     * Problems that block dispatch: not enough stock, or a line whose unit cannot
     * be turned into the product's unit.
     * @return string[]
     */
    public static function shortages(Invoice $invoice, ?array $lines = null): array
    {
        $out = [];
        foreach ($lines ?? self::invoiceLines($invoice) as $l) {
            $p    = $l['product'];
            $have = (float)$p->stock_qty;
            if ($l['bad']) {
                $out[] = $p->item_name . ': invoiced in ' . implode(', ', $l['bad']) . ' but stock is kept in ' . $p->units
                    . ' — these cannot be converted. Correct the unit on the invoice.';
            }
            if (!Product::unitAllowsDecimals($p->units) && abs($l['qty'] - round($l['qty'])) > 0.0005) {
                $out[] = $p->item_name . ': ' . self::fmtUnit($l['qty'], $p->units) . ' is not a whole number — ' . $p->units . ' are counted whole.';
            }
            if ($l['qty'] > $have + 0.0005) {
                $out[] = $p->item_name . ': needs ' . self::fmtUnit($l['qty'], $p->units) . ', only ' . self::fmtUnit($have, $p->units) . ' in stock';
            }
        }
        return $out;
    }
    /**
     * Marks the invoice dispatched and takes its goods out of stock, all or nothing.
     * @return string[] errors (empty = done)
     */
    public static function dispatch(Invoice $invoice): array
    {
        if (!self::canDispatch($invoice)) {
            return ['This invoice cannot be dispatched (draft, cancelled or already dispatched).'];
        }
        $db = Yii::$app->db;
        $tx = $db->beginTransaction();
        try {
            // Re-read the flag under a lock: a second click must not dispatch twice.
            $flag = $db->createCommand('SELECT dispatch_status FROM ' . Invoice::tableName() . ' WHERE id = :id FOR UPDATE', [':id' => $invoice->id])->queryScalar();
            if ((int)$flag) {
                $tx->rollBack();
                return ['This invoice was already dispatched.'];
            }
            $lines = self::invoiceLines($invoice);
            // Lock and read the products afresh so the check uses current stock.
            foreach ($lines as $id => $l) {
                $lines[$id]['product']->stock_qty = $db->createCommand('SELECT stock_qty FROM ' . Product::tableName() . ' WHERE id = :id FOR UPDATE', [':id' => $id])->queryScalar();
            }
            if ($short = self::shortages($invoice, $lines)) {
                $tx->rollBack();
                return array_merge(['Cannot dispatch yet:'], $short);
            }
            $ref = ['type' => 'invoice', 'id' => (int)$invoice->id, 'no' => $invoice->invoice_no ?: ('#' . $invoice->id)];
            foreach ($lines as $id => $l) {
                self::move($id, StockMovement::TYPE_DISPATCH, -$l['qty'], $ref, 'Dispatched against invoice ' . $ref['no']);
            }
            $invoice->dispatch_status = 1;
            $invoice->dispatched_at   = date('Y-m-d H:i:s');
            $invoice->dispatched_by   = (int)Yii::$app->user->id;
            $invoice->updateAttributes(['dispatch_status', 'dispatched_at', 'dispatched_by']);
            $tx->commit();
            return [];
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
    }

    /**
     * Puts back exactly what this invoice's dispatch took out (from the history,
     * so later edits to the lines do not matter) and clears the dispatched flag.
     */
    public static function undoDispatch(Invoice $invoice, ?string $reason = null): void
    {
        $db = Yii::$app->db;
        $tx = $db->beginTransaction();
        try {
            $flag = $db->createCommand('SELECT dispatch_status FROM ' . Invoice::tableName() . ' WHERE id = :id FOR UPDATE', [':id' => $invoice->id])->queryScalar();
            if (!(int)$flag) {
                $tx->rollBack();
                return;
            }
            $net = StockMovement::find()->select(['product_id', 'n' => new Expression('SUM(qty_change)')])
                ->where(['ref_type' => 'invoice', 'ref_id' => $invoice->id])->groupBy('product_id')->asArray()->all();
            $ref = ['type' => 'invoice', 'id' => (int)$invoice->id, 'no' => $invoice->invoice_no ?: ('#' . $invoice->id)];
            foreach ($net as $r) {
                $back = -round((float)$r['n'], 3);
                if ($back > 0) {
                    self::move((int)$r['product_id'], StockMovement::TYPE_UNDISPATCH, $back, $ref,
                        'Dispatch undone for invoice ' . $ref['no'] . ($reason ? ' — ' . $reason : ''));
                }
            }
            $invoice->dispatch_status = 0;
            $invoice->dispatched_at   = null;
            $invoice->dispatched_by   = null;
            $invoice->updateAttributes(['dispatch_status', 'dispatched_at', 'dispatched_by']);
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
    }
}
