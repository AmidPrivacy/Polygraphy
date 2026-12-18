<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListOrdersRequest;
use App\Http\Resources\Admin\OrderEventResource;
use App\Http\Resources\Admin\OrderResource;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    /**
     * Paginated order list, newest first, with optional filters and a search over
     * order number, customer name, phone and email.
     */
    public function index(ListOrdersRequest $request): AnonymousResourceCollection|Response
    {
        $filters = $request->validated();
        $search = trim((string) ($filters['search'] ?? ''));
        $direction = ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc';

        $orders = Order::query()
            ->when($filters['status'] ?? null, fn (Builder $q, string $v) => $q->where('status', $v))
            ->when($filters['payment_status'] ?? null, fn (Builder $q, string $v) => $q->where('payment_status', $v))
            ->when($filters['payment_method'] ?? null, fn (Builder $q, string $v) => $q->where('payment_method', $v))
            ->when($filters['from'] ?? null, fn (Builder $q, string $v) => $q->where('created_at', '>=', $v))
            // Whole days; '< next day' keeps the created_at index usable and needs no 23:59:59.
            ->when($filters['to'] ?? null, fn (Builder $q, string $v) => $q->where('created_at', '<', Carbon::parse($v)->addDay()->toDateString()))
            ->when($search !== '', function (Builder $q) use ($search) {
                // Treat % and _ typed in the search box literally. An explicit ESCAPE works the
                // same on MySQL and SQLite (which has no default escape character); '!' is
                // escaped first so the escapes added for % and _ are not doubled.
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
                $q->where(function (Builder $w) use ($like) {
                    foreach (['order_number', 'customer_name', 'customer_phone', 'customer_email'] as $column) {
                        $w->orWhereRaw("{$column} like ? escape '!'", [$like]);
                    }
                });
            })
            // id breaks ties so pages never overlap or skip orders created in the same second.
            ->orderBy('created_at', $direction)
            ->orderBy('id', $direction)
            ->paginate((int) ($filters['per_page'] ?? 25))
            ->withQueryString();

        if ($request->expectsJson()) {
            return OrderResource::collection($orders);
        }

        return Inertia::render('admin/orders/index', [
            'orders' => OrderResource::collection($orders),
            'filters' => (object) $filters,
        ]);
    }

    /**
     * One order with its product, design, the layout as ordered, and its history.
     */
    public function show(Order $order): Response
    {
        $order->load(['productVariant.product:id,name_az', 'design:id,title,share_as_template,template_approved']);

        return Inertia::render('admin/orders/show', [
            // resolve(): plain objects, not wrapped in "data" like an API response.
            'order' => OrderResource::make($order)->resolve(),
            'layout' => $order->layout_json ?? $order->design->layout_json,
            'events' => OrderEventResource::collection($order->events()->with('user:id,name')->get())->resolve(),
        ]);
    }

    /**
     * Confirm a pending order. Saving the new status queues the print file
     * (see Order::booted()) once this transaction commits.
     */
    public function confirm(Request $request, Order $order): OrderResource|RedirectResponse
    {
        $order = DB::transaction(function () use ($request, $order): Order {
            // Lock the row so two admins clicking at once confirm (and render) only once.
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status !== OrderStatus::PendingConfirmation) {
                throw ValidationException::withMessages([
                    'status' => "Yalnız təsdiq gözləyən sifarişlər təsdiqlənə bilər; bu sifarişin statusu: «{$locked->status->labelAz()}».",
                ]);
            }

            if ($locked->payment_method->requiresPaymentBeforeConfirmation() && $locked->payment_status !== PaymentStatus::Paid) {
                throw ValidationException::withMessages([
                    'payment_status' => "«{$locked->payment_method->labelAz()}» sifarişini təsdiqləməzdən əvvəl ödənişi «Ödənilib» kimi qeyd edin; hazırda: «{$locked->payment_status->labelAz()}».",
                ]);
            }

            $locked->update(['status' => OrderStatus::Confirmed, 'confirmed_at' => now()]);
            $locked->recordEvent(OrderEventType::Confirmed, $request->user());

            return $locked;
        });

        return $this->respond($request, $order, 'Sifariş təsdiqləndi; çap faylı hazırlanır.');
    }

    /**
     * Record that the payment was received (card transfer seen, terminal slip, or cash
     * collected). Confirming the order stays a separate step. The optional note goes to
     * the order's history; payment_note is left for the customer's own note.
     */
    public function markPaid(Request $request, Order $order): OrderResource|RedirectResponse
    {
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $note = trim((string) ($validated['note'] ?? ''));

        $order = DB::transaction(function () use ($request, $order, $note): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->payment_status === PaymentStatus::Paid) {
                throw ValidationException::withMessages([
                    'payment_status' => 'Bu sifariş artıq «Ödənilib» kimi qeyd olunub.',
                ]);
            }

            if ($locked->status === OrderStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'status' => 'Ləğv edilmiş sifariş «Ödənilib» kimi qeyd edilə bilməz.',
                ]);
            }

            $locked->update([
                'payment_status' => PaymentStatus::Paid,
                'paid_at' => now(),
            ]);
            $locked->recordEvent(OrderEventType::MarkedPaid, $request->user(), $note === '' ? null : $note);

            return $locked;
        });

        return $this->respond($request, $order, 'Ödəniş «Ödənilib» kimi qeyd edildi.');
    }

    /**
     * Undo a payment marked by mistake. The required reason goes to the order's history.
     */
    public function undoPayment(Request $request, Order $order): OrderResource|RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'payment_status' => ['nullable', Rule::in([PaymentStatus::Unpaid->value, PaymentStatus::PendingVerification->value])],
        ]);
        $reason = trim($validated['reason']);
        $revertTo = PaymentStatus::from($validated['payment_status'] ?? PaymentStatus::Unpaid->value);

        $order = DB::transaction(function () use ($request, $order, $reason, $revertTo): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->payment_status !== PaymentStatus::Paid) {
                throw ValidationException::withMessages([
                    'payment_status' => 'Bu sifariş «Ödənilib» kimi qeyd olunmayıb.',
                ]);
            }

            // Card/terminal orders were confirmed on the strength of the payment; don't leave them confirmed but unpaid.
            if ($locked->payment_method->requiresPaymentBeforeConfirmation()
                && ! in_array($locked->status, [OrderStatus::PendingConfirmation, OrderStatus::Cancelled], true)) {
                throw ValidationException::withMessages([
                    'status' => "«{$locked->payment_method->labelAz()}» sifarişinin ödənişi status «{$locked->status->labelAz()}» olduqdan sonra geri alına bilməz.",
                ]);
            }

            $locked->update([
                'payment_status' => $revertTo,
                'paid_at' => null,
            ]);
            $locked->recordEvent(OrderEventType::PaymentUndone, $request->user(), $reason);

            return $locked;
        });

        return $this->respond($request, $order, 'Ödəniş geri alındı.');
    }

    /**
     * Cancel an order that has not shipped yet. The payment is left as it is: refund a
     * paid order outside the system, then undo its payment.
     */
    public function cancel(Request $request, Order $order): OrderResource|RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $reason = trim($validated['reason']);

        $order = DB::transaction(function () use ($request, $order, $reason): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! $locked->status->isCancellable()) {
                throw ValidationException::withMessages([
                    'status' => "«{$locked->status->labelAz()}» statusundakı sifariş ləğv edilə bilməz.",
                ]);
            }

            $locked->update([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);
            $locked->recordEvent(OrderEventType::Cancelled, $request->user(), $reason);

            return $locked;
        });

        return $this->respond($request, $order, 'Sifariş ləğv edildi.');
    }

    /**
     * Reopen a cancelled order. It goes back to awaiting confirmation rather than to its
     * old status, so confirming it again re-checks payment and rebuilds the print file.
     */
    public function reopen(Request $request, Order $order): OrderResource|RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $reason = trim((string) ($validated['reason'] ?? ''));

        $order = DB::transaction(function () use ($request, $order, $reason): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status !== OrderStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'status' => "Yalnız ləğv edilmiş sifarişlər yenidən açıla bilər; bu sifarişin statusu: «{$locked->status->labelAz()}».",
                ]);
            }

            $locked->update([
                'status' => OrderStatus::PendingConfirmation,
                'confirmed_at' => null,
                'cancelled_at' => null,
                'cancellation_reason' => null,
            ]);
            // The cleared cancellation reason survives in this event's changes.
            $locked->recordEvent(OrderEventType::Reopened, $request->user(), $reason === '' ? null : $reason);

            return $locked;
        });

        return $this->respond($request, $order, 'Sifariş yenidən açıldı.');
    }

    /**
     * Move the payment forward: unpaid → pending_verification (transfer reported, not yet
     * checked) → paid. Going back is undoPayment, which asks for a reason.
     */
    public function updatePaymentStatus(Request $request, Order $order): OrderResource|RedirectResponse
    {
        $validated = $request->validate([
            'payment_status' => ['required', Rule::in([PaymentStatus::PendingVerification->value, PaymentStatus::Paid->value])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validated['payment_status'] === PaymentStatus::Paid->value) {
            return $this->markPaid($request, $order);
        }
        $note = trim((string) ($validated['note'] ?? ''));

        $order = DB::transaction(function () use ($request, $order, $note): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->payment_status !== PaymentStatus::Unpaid) {
                throw ValidationException::withMessages([
                    'payment_status' => "Yalnız ödənilməmiş sifariş yoxlanışa göndərilə bilər; hazırda: «{$locked->payment_status->labelAz()}».",
                ]);
            }
            if ($locked->status === OrderStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'status' => 'Ləğv edilmiş sifarişin ödəniş statusu dəyişdirilə bilməz.',
                ]);
            }

            $locked->update(['payment_status' => PaymentStatus::PendingVerification]);
            $locked->recordEvent(OrderEventType::PaymentPendingVerification, $request->user(), $note === '' ? null : $note);

            return $locked;
        });

        return $this->respond($request, $order, 'Ödəniş yoxlanışa göndərildi.');
    }

    /**
     * Move the order one production step: pending_confirmation → confirmed → printing →
     * ready → shipped. The target must be the next step, so a double click can't skip one.
     * Printing needs the print file; ready and shipped stamp printed_at and shipped_at.
     */
    public function updateStatus(Request $request, Order $order): OrderResource|RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_map(
                fn (OrderStatus $s) => $s->value,
                [OrderStatus::Confirmed, OrderStatus::Printing, OrderStatus::Ready, OrderStatus::Shipped],
            ))],
        ]);
        $target = OrderStatus::from($validated['status']);

        // Confirmation has its own payment rule and queues the print file.
        if ($target === OrderStatus::Confirmed) {
            return $this->confirm($request, $order);
        }

        $order = DB::transaction(function () use ($request, $order, $target): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status->next() !== $target) {
                throw ValidationException::withMessages([
                    'status' => $locked->status->next() === null
                        ? "«{$locked->status->labelAz()}» statusundakı sifariş növbəti mərhələyə keçə bilməz."
                        : "«{$locked->status->labelAz()}» statusundakı sifariş yalnız «{$locked->status->next()->labelAz()}» mərhələsinə keçə bilər.",
                ]);
            }
            if ($target === OrderStatus::Printing && $locked->print_file_path === null) {
                throw ValidationException::withMessages([
                    'print_file' => 'Çap faylı hələ hazır deyil.',
                ]);
            }

            $locked->update(['status' => $target] + match ($target) {
                OrderStatus::Ready => ['printed_at' => now()],
                OrderStatus::Shipped => ['shipped_at' => now()],
                default => [],
            });
            $locked->recordEvent(OrderEventType::StatusChanged, $request->user());

            return $locked;
        });

        return $this->respond($request, $order, "Sifarişin yeni statusu: «{$order->status->labelAz()}».");
    }

    /**
     * Download the order's print PDF.
     */
    public function downloadPrintFile(Order $order): StreamedResponse
    {
        $disk = Storage::disk(config('print.disk'));
        abort_unless($order->print_file_path !== null && $disk->exists($order->print_file_path), 404);

        return $disk->download($order->print_file_path, $order->order_number.'.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * The order's history, oldest first.
     */
    public function events(Order $order): AnonymousResourceCollection
    {
        return OrderEventResource::collection($order->events()->with('user:id,name')->get());
    }

    /** JSON clients get the order; Inertia/form posts go back to the page they came from, with a toast. */
    private function respond(Request $request, Order $order, string $message): OrderResource|RedirectResponse
    {
        if ($request->expectsJson()) {
            return OrderResource::make($order);
        }
        Inertia::flash('toast', $message);

        return back();
    }
}
