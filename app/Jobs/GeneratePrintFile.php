<?php

namespace App\Jobs;

use App\Enums\OrderEventType;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Print\PrintFileRenderer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/**
 * Renders the order's design to a 300 DPI print PDF (bleed included) and
 * stores its path, relative to config('print.disk'), in orders.print_file_path.
 */
class GeneratePrintFile implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public Order $order) {}

    public function uniqueId(): string
    {
        return (string) $this->order->id;
    }

    public function handle(PrintFileRenderer $renderer): void
    {
        $order = $this->order->fresh(['design']) ?? $this->order;

        // Cancelled while the job was waiting in the queue.
        if ($order->status === OrderStatus::Cancelled) {
            return;
        }

        // Print what was ordered, not later edits (older orders have no snapshot).
        $design = $order->design;
        if ($order->layout_json !== null) {
            $design->layout_json = $order->layout_json;
        }
        $pdf = $renderer->render($design);

        $disk = Storage::disk(config('print.disk'));
        $path = config('print.directory').'/'.$order->order_number.'.pdf';

        if (! $disk->put($path, $pdf)) {
            throw new \RuntimeException("Could not write print file {$path}.");
        }

        if ($order->print_file_path !== null && $order->print_file_path !== $path) {
            $disk->delete($order->print_file_path);
        }

        $order->update(['print_file_path' => $path]);
        $order->recordEvent(OrderEventType::PrintFileGenerated);
    }
}
