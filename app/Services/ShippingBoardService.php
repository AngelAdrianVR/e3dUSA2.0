<?php

namespace App\Services;

use App\Models\Holiday;
use App\Models\Shipment;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Control integrado de antiguedad y salida de embarques.
 *
 * Calcula la antiguedad operativa (dias habiles desde el ingreso a embarques),
 * el cumplimiento comercial contra la fecha tentativa de entrega y los periodos
 * documentados de espera por orden de compra.
 */
class ShippingBoardService
{
    public const MIN_SALE_ID = 3540;

    /**
     * Los envios cerrados por la migracion de ordenes antiguas llevan este
     * evento y se excluyen del historial y de las estadisticas.
     */
    public const LEGACY_CLOSED_EVENT = 'cierre_historico';

    /**
     * Las ordenes anteriores a este ID se consideran historico antiguo y no
     * participan en el control de embarques.
     */
    public int $minSaleId = self::MIN_SALE_ID;

    private ?array $holidayMonthDays = null;

    private array $holidayDatesByYear = [];

    public function pendingShipments(): Collection
    {
        $shipments = Shipment::query()
            ->where('status', '!=', 'Enviado')
            ->whereRelation('sale', 'id', '>=', $this->minSaleId)
            ->with($this->relations())
            ->get();

        return $shipments
            ->filter(fn (Shipment $shipment) => $shipment->sale && $shipment->sale->isReadyForShippingBoard())
            ->map(fn (Shipment $shipment) => $this->mapShipment($shipment, false))
            ->sort(function (array $a, array $b) {
                return [
                    $b['entered_shipping_at'] ?? '',
                    $b['sale_id'] ?? 0,
                    $b['id'] ?? 0,
                ] <=> [
                    $a['entered_shipping_at'] ?? '',
                    $a['sale_id'] ?? 0,
                    $a['id'] ?? 0,
                ];
            })
            ->values();
    }

    public function sentShipments(): Collection
    {
        return Shipment::query()
            ->where('status', 'Enviado')
            ->whereDoesntHave('shippingEvents', fn ($query) => $query->where('type', self::LEGACY_CLOSED_EVENT))
            ->whereRelation('sale', 'id', '>=', $this->minSaleId)
            ->with($this->relations())
            ->orderByDesc('sent_at')
            ->get()
            ->map(fn (Shipment $shipment) => $this->mapShipment($shipment, true))
            ->values();
    }

    public function filterPending(Collection $items, array $filters): Collection
    {
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        $sellerId = $filters['seller_id'] ?? null;
        $semaforo = $filters['semaforo'] ?? null;
        $committed = $filters['committed'] ?? null;
        $onlyWaitingOc = (bool) ($filters['oc_wait'] ?? false);

        return $items->filter(function (array $item) use ($search, $sellerId, $semaforo, $committed, $onlyWaitingOc) {
            if ($search !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $item['folio'],
                    $item['branch_name'],
                    $item['seller_name'],
                    $item['tracking_guide'],
                    $item['shipping_company'],
                    implode(' ', array_column($item['products'], 'name')),
                ]));

                if (!str_contains($haystack, $search)) {
                    return false;
                }
            }

            if (!in_array($sellerId, [null, '', 'all', 'todos'], true)
                && (string) $item['seller_id'] !== (string) $sellerId) {
                return false;
            }

            if ($semaforo && $semaforo !== 'todos' && $item['semaforo'] !== $semaforo) {
                return false;
            }

            if ($committed && $committed !== 'todos' && $item['committed_status'] !== $committed) {
                return false;
            }

            if ($onlyWaitingOc && !$item['is_waiting_oc']) {
                return false;
            }

            return true;
        })->values();
    }

    public function filterHistory(Collection $items, array $filters): Collection
    {
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        $sellerId = $filters['seller_id'] ?? null;
        $compliance = $filters['compliance'] ?? null;
        $from = !empty($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : null;
        $to = !empty($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : null;

        return $items->filter(function (array $item) use ($search, $sellerId, $compliance, $from, $to) {
            if ($search !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $item['folio'],
                    $item['branch_name'],
                    $item['seller_name'],
                    $item['tracking_guide'],
                    $item['shipping_company'],
                    implode(' ', array_column($item['products'], 'name')),
                ]));

                if (!str_contains($haystack, $search)) {
                    return false;
                }
            }

            if ($sellerId && (string) $item['seller_id'] !== (string) $sellerId) {
                return false;
            }

            if ($compliance && $compliance !== 'todos' && $item['compliance'] !== $compliance) {
                return false;
            }

            if ($item['sent_at']) {
                $sentAt = Carbon::parse($item['sent_at']);
                if ($from && $sentAt->lt($from)) {
                    return false;
                }
                if ($to && $sentAt->gt($to)) {
                    return false;
                }
            } elseif ($from || $to) {
                return false;
            }

            return true;
        })->values();
    }

    public function paginate(Collection $items, int $page = 1, int $perPage = 20): array
    {
        $total = $items->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $lastPage));

        return [
            'data' => $items->forPage($page, $perPage)->values()->all(),
            'current_page' => $page,
            'last_page' => $lastPage,
            'per_page' => $perPage,
            'total' => $total,
        ];
    }

    public function indicators(Collection $pending, Collection $history): array
    {
        $bySemaforo = ['verde' => 0, 'amarillo' => 0, 'rojo' => 0, 'morado' => 0];
        $byCommitted = ['vencida' => 0, 'vence_hoy' => 0, 'proxima' => 0, 'vigente' => 0, 'sin_fecha' => 0];
        $bySeller = [];
        $waiting = collect();

        foreach ($pending as $item) {
            $bySemaforo[$item['semaforo']] = ($bySemaforo[$item['semaforo']] ?? 0) + 1;
            $byCommitted[$item['committed_status']] = ($byCommitted[$item['committed_status']] ?? 0) + 1;

            $sellerKey = $item['seller_id'] ?? 'sin-vendedor';
            if (!isset($bySeller[$sellerKey])) {
                $bySeller[$sellerKey] = [
                    'seller_id' => $item['seller_id'],
                    'seller_name' => $item['seller_name'] ?: 'Sin vendedor',
                    'count' => 0,
                ];
            }
            $bySeller[$sellerKey]['count']++;

            if ($item['is_waiting_oc']) {
                $waiting->push($item);
            }
        }

        usort($bySeller, fn ($a, $b) => $b['count'] <=> $a['count']);

        $now = now();
        $todayStart = $now->copy()->startOfDay();
        $weekStart = $now->copy()->subDays(6)->startOfDay();
        $monthStart = $now->copy()->subDays(29)->startOfDay();

        $sentInWindow = fn (Carbon $from) => $history->filter(function (array $item) use ($from) {
            return $item['sent_at'] && Carbon::parse($item['sent_at'])->gte($from);
        })->count();

        $evaluated = $history->filter(fn (array $item) => $item['compliance'] !== null);
        $compliant = $evaluated->filter(fn (array $item) => $item['compliance'] === 'cumplida')->count();

        $historyBySeller = [];
        $historyByClient = [];

        foreach ($history as $item) {
            $sellerKey = $item['seller_id'] ?? 'sin-vendedor';
            if (!isset($historyBySeller[$sellerKey])) {
                $historyBySeller[$sellerKey] = [
                    'seller_id' => $item['seller_id'],
                    'seller_name' => $item['seller_name'] ?: 'Sin vendedor',
                    'sent' => 0,
                    'compliant' => 0,
                    'waiting_oc' => 0,
                ];
            }
            $historyBySeller[$sellerKey]['sent']++;
            if ($item['compliance'] === 'cumplida') {
                $historyBySeller[$sellerKey]['compliant']++;
            }
            if ($item['had_oc_wait']) {
                $historyBySeller[$sellerKey]['waiting_oc']++;
            }

            $clientKey = $item['branch_id'] ?? 'sin-cliente';
            if (!isset($historyByClient[$clientKey])) {
                $historyByClient[$clientKey] = [
                    'branch_id' => $item['branch_id'],
                    'branch_name' => $item['branch_name'] ?: 'Sin cliente',
                    'sent' => 0,
                    'compliant' => 0,
                ];
            }
            $historyByClient[$clientKey]['sent']++;
            if ($item['compliance'] === 'cumplida') {
                $historyByClient[$clientKey]['compliant']++;
            }
        }

        foreach ($historyBySeller as &$seller) {
            $seller['compliance_pct'] = $seller['sent'] > 0 ? round(($seller['compliant'] / $seller['sent']) * 100, 1) : 0;
        }
        unset($seller);

        foreach ($historyByClient as &$client) {
            $client['compliance_pct'] = $client['sent'] > 0 ? round(($client['compliant'] / $client['sent']) * 100, 1) : 0;
        }
        unset($client);

        usort($historyBySeller, fn ($a, $b) => $b['sent'] <=> $a['sent']);
        usort($historyByClient, fn ($a, $b) => $b['sent'] <=> $a['sent']);

        $exitsTrend = [];
        for ($i = 13; $i >= 0; $i--) {
            $day = $now->copy()->subDays($i)->startOfDay();
            $dayEnd = $day->copy()->endOfDay();
            $count = $history->filter(function (array $item) use ($day, $dayEnd) {
                if (!$item['sent_at']) {
                    return false;
                }

                $sentAt = Carbon::parse($item['sent_at']);

                return $sentAt->gte($day) && $sentAt->lte($dayEnd);
            })->count();

            $exitsTrend[] = [
                'date' => $day->format('Y-m-d'),
                'label' => $day->format('d/m'),
                'count' => $count,
            ];
        }

        return [
            'total_pending' => $pending->count(),
            'by_semaforo' => $bySemaforo,
            'pending_by_seller' => $bySeller,
            'by_committed_status' => $byCommitted,
            'waiting_oc_count' => $waiting->count(),
            'waiting_oc_avg_age' => round((float) ($waiting->avg('age_business_days') ?? 0), 1),
            'waiting_oc_avg_days' => round((float) ($waiting->avg('oc_wait_days') ?? 0), 1),
            'avg_physical_days' => round((float) ($history->avg('age_business_days') ?? 0), 1),
            'avg_evaluable_days' => round((float) ($history->avg('evaluable_commercial_days') ?? 0), 1),
            'avg_commercial_delay_days' => round((float) ($history->avg('commercial_delay_days') ?? 0), 1),
            'avg_pending_age_days' => round((float) ($pending->avg('age_business_days') ?? 0), 1),
            'exits_today' => $sentInWindow($todayStart),
            'exits_week' => $sentInWindow($weekStart),
            'exits_month' => $sentInWindow($monthStart),
            'evaluated_count' => $evaluated->count(),
            'compliant_count' => $compliant,
            'compliance_pct' => $evaluated->count() > 0 ? round(($compliant / $evaluated->count()) * 100, 1) : 0,
            'history_by_seller' => array_slice($historyBySeller, 0, 10),
            'history_by_client' => array_slice($historyByClient, 0, 10),
            'exits_trend' => $exitsTrend,
        ];
    }

    /**
     * Ranking de vendedores por retraso acumulado: primero los que tienen mas
     * dias de retraso comercial y al final los de mejor desempeno.
     */
    public function sellerDelayRanking(Collection $pending, Collection $history): array
    {
        $ranking = [];

        $register = function (array $item, bool $isPending) use (&$ranking) {
            $sellerKey = $item['seller_id'] ?? 'sin-vendedor';

            if (!isset($ranking[$sellerKey])) {
                $ranking[$sellerKey] = [
                    'seller_id' => $item['seller_id'],
                    'seller_name' => $item['seller_name'] ?: 'Sin vendedor',
                    'shipments' => 0,
                    'pending' => 0,
                    'sent' => 0,
                    'delayed_count' => 0,
                    'delay_days_total' => 0,
                    'evaluated' => 0,
                    'compliant' => 0,
                ];
            }

            $ranking[$sellerKey]['shipments']++;
            $ranking[$sellerKey][$isPending ? 'pending' : 'sent']++;

            $delayDays = (int) ($item['commercial_delay_days'] ?? 0);
            if ($delayDays > 0) {
                $ranking[$sellerKey]['delayed_count']++;
                $ranking[$sellerKey]['delay_days_total'] += $delayDays;
            }

            if (($item['compliance'] ?? null) !== null) {
                $ranking[$sellerKey]['evaluated']++;
                if ($item['compliance'] === 'cumplida') {
                    $ranking[$sellerKey]['compliant']++;
                }
            }
        };

        foreach ($pending as $item) {
            $register($item, true);
        }

        foreach ($history as $item) {
            $register($item, false);
        }

        foreach ($ranking as &$seller) {
            $seller['avg_delay_days'] = $seller['delayed_count'] > 0
                ? round($seller['delay_days_total'] / $seller['delayed_count'], 1)
                : 0;
            $seller['compliance_pct'] = $seller['evaluated'] > 0
                ? round(($seller['compliant'] / $seller['evaluated']) * 100, 1)
                : null;
            unset($seller['evaluated'], $seller['compliant']);
        }
        unset($seller);

        usort($ranking, function (array $a, array $b) {
            return ($b['delay_days_total'] <=> $a['delay_days_total'])
                ?: ($b['delayed_count'] <=> $a['delayed_count'])
                ?: strcmp($a['seller_name'], $b['seller_name']);
        });

        return array_values($ranking);
    }

    public function businessDaysBetween(Carbon $start, Carbon $end): int
    {
        $startDay = $start->copy()->startOfDay();
        $endDay = $end->copy()->startOfDay();

        if ($endDay->lte($startDay)) {
            return 0;
        }

        $totalDays = (int) $startDay->diffInDays($endDay);
        $fullWeeks = intdiv($totalDays, 7);
        $remainingDays = $totalDays % 7;
        $weekdays = $fullWeeks * 5;

        $cursor = $startDay->copy()->addDays($fullWeeks * 7);
        for ($i = 0; $i < $remainingDays; $i++) {
            $cursor->addDay();
            if (!$cursor->isWeekend()) {
                $weekdays++;
            }
        }

        $holidays = $this->countHolidayOccurrences($startDay, $endDay);

        return max(0, $weekdays - $holidays);
    }

    private function countHolidayOccurrences(Carbon $startExclusive, Carbon $endInclusive): int
    {
        $holidays = $this->holidayMonthDays();

        if (empty($holidays)) {
            return 0;
        }

        $count = 0;
        $startYear = $startExclusive->year;
        $endYear = $endInclusive->year;

        for ($year = $startYear; $year <= $endYear; $year++) {
            foreach ($this->holidayDatesForYear($year) as $holidayDate) {
                if ($holidayDate->gt($startExclusive)
                    && $holidayDate->lte($endInclusive)
                    && !$holidayDate->isWeekend()) {
                    $count++;
                }
            }
        }

        return $count;
    }

    private function holidayDatesForYear(int $year): array
    {
        if (!isset($this->holidayDatesByYear[$year])) {
            $dates = [];

            foreach ($this->holidayMonthDays() as $monthDay) {
                try {
                    $dates[] = Carbon::createFromFormat('Y-m-d', $year . '-' . $monthDay)->startOfDay();
                } catch (\Throwable $e) {
                    continue;
                }
            }

            $this->holidayDatesByYear[$year] = $dates;
        }

        return $this->holidayDatesByYear[$year];
    }

    public function isBusinessDay(Carbon $date): bool
    {
        if ($date->isSaturday() || $date->isSunday()) {
            return false;
        }

        return !in_array($date->format('m-d'), $this->holidayMonthDays(), true);
    }

    private function holidayMonthDays(): array
    {
        if ($this->holidayMonthDays === null) {
            $this->holidayMonthDays = Holiday::query()
                ->where('is_active', true)
                ->pluck('date')
                ->map(fn ($date) => Carbon::parse($date)->format('m-d'))
                ->unique()
                ->values()
                ->all();
        }

        return $this->holidayMonthDays;
    }

    private function relations(): array
    {
        return [
            'media',
            'promiseDateHistories',
            'shippingEvents',
            'shipmentProducts.saleProduct.product:id,name,code',
            'shipmentProducts.saleProduct.product.media',
            'sale:id,branch_id,user_id,type,status,oce_status,promise_date,authorized_at',
            'sale.branch:id,name',
            'sale.user:id,name',
            'sale.productions' => fn ($query) => $query->select(
                'productions.id',
                'productions.sale_product_id',
                'productions.status',
                'productions.finished_at'
            ),
            'sale.saleProducts' => fn ($query) => $query->select(
                'sale_products.id',
                'sale_products.sale_id',
                'sale_products.quantity_to_produce'
            ),
            'sale.media' => fn ($query) => $query->whereIn('collection_name', ['oce_media', 'oce_request_evidence']),
        ];
    }

    private function mapShipment(Shipment $shipment, bool $sent): array
    {
        $sale = $shipment->sale;
        $enteredAt = $shipment->entered_shipping_at
            ? Carbon::parse($shipment->entered_shipping_at)
            : $this->fallbackEntryAt($shipment);
        $evalAt = $sent
            ? ($shipment->sent_at ? Carbon::parse($shipment->sent_at) : now())
            : now();
        $promiseDate = $shipment->promise_date
            ? Carbon::parse($shipment->promise_date)->startOfDay()
            : null;

        $oceStatus = strtoupper(trim((string) ($sale?->oce_status ?? '')));
        $waitingFromSale = $oceStatus === 'EN ESPERA DE OC';
        $isWaitingOc = !$sent && ($waitingFromSale || ($oceStatus === '' && $shipment->isWaitingOc()));
        $waitFallbackStart = $isWaitingOc && !$shipment->oc_wait_started_at ? $enteredAt : null;
        $ageDays = $this->businessDaysBetween($enteredAt, $evalAt);
        $ocWaitDays = $this->ocWaitDays($shipment, $waitFallbackStart);
        $operationalLevel = $ageDays <= 1 ? 'verde' : ($ageDays === 2 ? 'amarillo' : 'rojo');
        $semaforo = $isWaitingOc ? 'morado' : $operationalLevel;
        $commercialDelayDays = $promiseDate
            ? $this->commercialDelayDays($shipment, $promiseDate, $evalAt, $waitFallbackStart)
            : 0;
        $evaluableCommercialDays = max(0, $ageDays - $ocWaitDays);
        $committedStatus = $this->committedStatus($promiseDate);

        $compliance = null;
        if ($promiseDate) {
            $compliance = $commercialDelayDays === 0 ? 'cumplida' : 'vencida';
        }

        $folioPrefix = $sale?->type === 'muestra' ? 'OM-' : ($sale?->type === 'stock' ? 'OS-' : 'OV-');
        $folio = $sale ? $folioPrefix . str_pad((string) $sale->id, 4, '0', STR_PAD_LEFT) : 'N/A';

        $products = $shipment->shipmentProducts->map(function ($shipmentProduct) {
            $product = $shipmentProduct->saleProduct?->product;

            return [
                'sale_product_id' => $shipmentProduct->sale_product_id,
                'product_id' => $product?->id,
                'name' => $product?->name ?? 'Producto',
                'code' => $product?->code,
                'image_url' => $this->productImageUrl($product),
                'quantity' => (int) $shipmentProduct->quantity,
            ];
        })->values()->all();

        $media = $shipment->media ?? collect();
        $saleMedia = $sale?->media ?? collect();
        $effectiveWaitStart = $shipment->oc_wait_started_at
            ? Carbon::parse($shipment->oc_wait_started_at)
            : $waitFallbackStart;
        $effectiveWaitEnd = $shipment->oc_wait_ended_at
            ? Carbon::parse($shipment->oc_wait_ended_at)
            : null;

        return [
            'id' => $shipment->id,
            'sale_id' => $shipment->sale_id,
            'folio' => $folio,
            'sale_type' => $sale?->type,
            'sale_oce_status' => $sale?->oce_status,
            'branch_id' => $sale?->branch_id,
            'branch_name' => $sale?->branch?->name ?? 'N/A',
            'seller_id' => $sale?->user_id,
            'seller_name' => $sale?->user?->name ?? 'Sin vendedor',
            'status' => $shipment->status,
            'promise_date' => $promiseDate ? $promiseDate->format('Y-m-d') : null,
            'original_promise_date' => $shipment->original_promise_date
                ? Carbon::parse($shipment->original_promise_date)->format('Y-m-d')
                : $promiseDate?->format('Y-m-d'),
            'entered_shipping_at' => $enteredAt->toIso8601String(),
            'sent_at' => $shipment->sent_at ? Carbon::parse($shipment->sent_at)->toIso8601String() : null,
            'sent_by' => $shipment->sent_by,
            'sent_registered_by' => $shipment->sent_registered_by,
            'shipping_company' => $shipment->shipping_company,
            'tracking_guide' => $shipment->tracking_guide,
            'notes' => $shipment->notes,
            'products' => $products,
            'total_quantity' => array_sum(array_column($products, 'quantity')),
            'age_business_days' => $ageDays,
            'age_calendar_days' => (int) $enteredAt->copy()->startOfDay()->diffInDays($evalAt->copy()->startOfDay()),
            'operational_semaforo' => $operationalLevel,
            'semaforo' => $semaforo,
            'is_waiting_oc' => $isWaitingOc,
            'had_oc_wait' => $shipment->oc_wait_started_at !== null
                || $shipment->oc_wait_ended_at !== null
                || $waitingFromSale,
            'oc_wait_started_at' => $effectiveWaitStart?->toIso8601String(),
            'oc_wait_ended_at' => $effectiveWaitEnd?->toIso8601String(),
            'oc_wait_days' => $ocWaitDays,
            'oc_wait_reason' => $shipment->oc_wait_reason
                ?? ($waitingFromSale ? 'Orden en espera de OC (definido en la OV)' : null),
            'oc_wait_started_by' => $shipment->oc_wait_started_by
                ?? ($waitingFromSale ? 'Estatus de la OV' : null),
            'oc_wait_ended_by' => $shipment->oc_wait_ended_by,
            'committed_status' => $committedStatus,
            'commercial_delay_days' => $commercialDelayDays,
            'is_due_date_exception' => $promiseDate
                && $promiseDate->lt(now()->startOfDay())
                && $this->isDayCoveredByOcWait($shipment, $promiseDate, $waitFallbackStart),
            'evaluable_commercial_days' => $evaluableCommercialDays,
            'compliance' => $compliance,
            'is_commercially_overdue' => !$sent && $commercialDelayDays > 0,
            'promise_date_history' => $shipment->promiseDateHistories->map(fn ($history) => [
                'previous_date' => $history->previous_date
                    ? Carbon::parse($history->previous_date)->format('Y-m-d')
                    : null,
                'new_date' => $history->new_date
                    ? Carbon::parse($history->new_date)->format('Y-m-d')
                    : null,
                'changed_by_name' => $history->changed_by_name,
                'changed_at' => $history->created_at?->toIso8601String(),
            ])->values()->all(),
            'shipping_events' => $shipment->shippingEvents->map(fn ($event) => [
                'type' => $event->type,
                'event_at' => $event->event_at?->toIso8601String(),
                'user_name' => $event->user_name,
                'description' => $event->description,
            ])->values()->all(),
            'oc_wait_evidence' => $this->mapMedia($media->where('collection_name', 'shipment-oc-wait-evidence')),
            'sale_oc_request_evidence' => $this->mapMedia($saleMedia->where('collection_name', 'oce_request_evidence')),
            'sale_oce_media' => $this->mapMedia($saleMedia->where('collection_name', 'oce_media')),
        ];
    }

    private function productImageUrl($product): ?string
    {
        if (!$product) {
            return null;
        }

        $media = $product->media ?? collect();
        $image = $media->firstWhere('collection_name', 'images') ?? $media->first();

        return $image?->original_url;
    }

    private function mapMedia(Collection $media): array
    {
        return $media->map(fn ($file) => [
            'id' => $file->id,
            'file_name' => $file->file_name,
            'mime_type' => $file->mime_type,
            'collection_name' => $file->collection_name,
            'original_url' => $file->original_url,
        ])->values()->all();
    }

    private function fallbackEntryAt(Shipment $shipment): Carbon
    {
        $sale = $shipment->sale;
        $productions = $sale?->productions ?? collect();
        $finishedAt = $productions->whereNotNull('finished_at')->max('finished_at');

        if ($finishedAt) {
            return Carbon::parse($finishedAt);
        }

        if ($sale?->authorized_at) {
            return Carbon::parse($sale->authorized_at);
        }

        return Carbon::parse($shipment->created_at ?? now());
    }

    private function ocWaitDays(Shipment $shipment, ?Carbon $fallbackStart = null): int
    {
        $interval = $this->ocWaitInterval($shipment, $fallbackStart);

        if (!$interval) {
            return 0;
        }

        return $this->businessDaysBetween($interval[0], $interval[1]);
    }

    private function ocWaitInterval(Shipment $shipment, ?Carbon $fallbackStart = null): ?array
    {
        $start = $shipment->oc_wait_started_at
            ? Carbon::parse($shipment->oc_wait_started_at)
            : $fallbackStart;

        if (!$start) {
            return null;
        }

        $end = $shipment->oc_wait_ended_at
            ? Carbon::parse($shipment->oc_wait_ended_at)
            : ($shipment->sent_at ? Carbon::parse($shipment->sent_at) : now());

        if ($end->lt($start)) {
            $end = $start->copy();
        }

        return [$start, $end];
    }

    private function isDayCoveredByOcWait(Shipment $shipment, Carbon $day, ?Carbon $fallbackStart = null): bool
    {
        $interval = $this->ocWaitInterval($shipment, $fallbackStart);

        if (!$interval) {
            return false;
        }

        [$start, $end] = $interval;

        return $start->lte($day->copy()->endOfDay())
            && $end->gte($day->copy()->startOfDay());
    }

    /**
     * Dias habiles de retraso comercial atribuibles al vendedor: se cuentan
     * los dias habiles posteriores a la fecha tentativa y se excluyen los
     * periodos documentados en espera de OC.
     */
    private function commercialDelayDays(Shipment $shipment, Carbon $promiseDate, Carbon $evalAt, ?Carbon $fallbackStart = null): int
    {
        if ($evalAt->lte($promiseDate->copy()->endOfDay())) {
            return 0;
        }

        $promiseDay = $promiseDate->copy()->startOfDay();
        $evalDay = $evalAt->copy()->startOfDay();
        $totalDelay = $this->businessDaysBetween($promiseDay, $evalDay);

        $interval = $this->ocWaitInterval($shipment, $fallbackStart);
        if (!$interval || $totalDelay <= 0) {
            return $totalDelay;
        }

        [$waitStart, $waitEnd] = $interval;
        $waitStartDay = $waitStart->copy()->startOfDay();
        $waitEndDay = $waitEnd->copy()->startOfDay();

        $overlapStart = $promiseDay->gt($waitStartDay->copy()->subDay())
            ? $promiseDay->copy()
            : $waitStartDay->copy()->subDay();
        $overlapEnd = $evalDay->lt($waitEndDay) ? $evalDay->copy() : $waitEndDay->copy();

        if ($overlapEnd->lte($overlapStart)) {
            return $totalDelay;
        }

        $overlapDays = $this->businessDaysBetween($overlapStart, $overlapEnd);

        return max(0, $totalDelay - $overlapDays);
    }

    private function committedStatus(?Carbon $promiseDate): string
    {
        if (!$promiseDate) {
            return 'sin_fecha';
        }

        $today = now()->startOfDay();

        if ($promiseDate->lt($today)) {
            return 'vencida';
        }

        if ($promiseDate->eq($today)) {
            return 'vence_hoy';
        }

        return $this->businessDaysBetween($today, $promiseDate) <= 3 ? 'proxima' : 'vigente';
    }
}
