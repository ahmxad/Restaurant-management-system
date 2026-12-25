<?php

use App\Actions\ChangeOrderStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use App\Models\User;
use Flux\Flux;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Kitchen')] class extends Component {
    #[Url(except: '')]
    public string $type = '';

    /**
     * IDs of the new orders this screen has already shown, so that only later ones ring.
     *
     * @var array<int, int|string>|null
     */
    #[Locked]
    public ?array $known = null;

    public function boot(): void
    {
        $this->authorize('work-kitchen');
    }

    /**
     * Being called is enough, because every call reads the orders again. Polling does the same without Reverb.
     */
    #[On('echo-private:orders,OrdersChanged')]
    public function refreshBoard(): void {}

    /**
     * Get every order that still needs cooking, of all types. The one that is due first comes first.
     *
     * @return Collection<int, Order>
     */
    private function unfinished(): Collection
    {
        return Order::query()
            ->with('items.addOns')
            ->whereIn('status', [OrderStatus::Placed, OrderStatus::Preparing])
            ->orderByRaw('coalesce(scheduled_for, created_at), id')
            ->get();
    }

    /**
     * @return Collection<int, Order>
     */
    private function ready(): Collection
    {
        return Order::query()
            ->with('items.addOns')
            ->where('status', OrderStatus::Ready)
            ->when(OrderType::tryFrom($this->type), fn ($query, OrderType $type) => $query->where('type', $type))
            ->latest('updated_at')
            ->limit(12)
            ->get();
    }

    /**
     * Move an order one step. The kitchen decides about cooking only; the rest belongs to the order screens.
     */
    public function advance(int $id, string $status, ChangeOrderStatus $changeStatus, #[CurrentUser] User $user): void
    {
        $target = OrderStatus::tryFrom($status);
        abort_unless(in_array($target, [OrderStatus::Preparing, OrderStatus::Ready], true), 403);

        $order = Order::query()->findOrFail($id);

        try {
            $changeStatus->handle($order, $target, $user);
            Flux::toast(variant: 'success', text: "Order {$order->number()}: {$target->label()}.");
        } catch (ValidationException $refusal) {
            // Two people tapped the same ticket, or the order was cancelled meanwhile.
            Flux::toast(variant: 'danger', text: "Order {$order->number()}: {$refusal->getMessage()}");
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function with(): array
    {
        $unfinished = $this->unfinished();
        $type = OrderType::tryFrom($this->type);
        $shown = $unfinished->filter(fn (Order $order): bool => $type === null || $order->type === $type);
        $new = $shown->where('status', OrderStatus::Placed);

        // The browser rings, and learns that the board is still up to date.
        $this->dispatch('board-updated', ring: $this->known !== null && $new->except($this->known)->isNotEmpty());
        $this->known = $unfinished->where('status', OrderStatus::Placed)->modelKeys();

        return [
            'columns' => [
                ['title' => 'New', 'orders' => $new, 'next' => OrderStatus::Preparing, 'action' => 'Start cooking'],
                ['title' => 'Cooking', 'orders' => $shown->where('status', OrderStatus::Preparing), 'next' => OrderStatus::Ready, 'action' => 'Mark as ready'],
                ['title' => 'Ready', 'orders' => $this->ready(), 'next' => null, 'action' => null],
            ],
        ];
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section
    wire:poll.15s.keep-alive
    x-data="{
        audio: null,
        stale: false,
        timer: null,
        init() { this.updated(false) },
        destroy() { clearTimeout(this.timer); this.audio && this.toggle() },
        updated(ring) {
            clearTimeout(this.timer);
            this.stale = false;
            this.timer = setTimeout(() => this.stale = true, 45000);
            if (ring) this.ring();
        },
        toggle() {
            if (this.audio) {
                Alpine.raw(this.audio).close();
                this.audio = null;
            } else {
                this.audio = new AudioContext();
                this.ring();
            }
        },
        ring() {
            if (! this.audio) return;
            const audio = Alpine.raw(this.audio);
            [0, 0.25, 0.5].forEach((delay) => {
                const tone = audio.createOscillator();
                const volume = audio.createGain();
                tone.frequency.value = 880;
                volume.gain.setValueAtTime(0.4, audio.currentTime + delay);
                volume.gain.exponentialRampToValueAtTime(0.001, audio.currentTime + delay + 0.2);
                tone.connect(volume).connect(audio.destination);
                tone.start(audio.currentTime + delay);
                tone.stop(audio.currentTime + delay + 0.2);
            });
        },
    }"
    x-on:board-updated.window="updated($event.detail.ring)"
>
    <x-admin.heading title="Kitchen" description="The order that is due first comes first.">
        {{-- Alpine owns this button; an update from the server must not reset its text. --}}
        <div wire:ignore>
            <flux:button icon="speaker-wave" class="h-12!" x-on:click="toggle()">
                <span x-text="audio ? 'Turn sound off' : 'Turn sound on'">Turn sound on</span>
            </flux:button>
        </div>
    </x-admin.heading>

    <div wire:ignore>
        <div x-show="stale" x-cloak role="alert" class="mb-6">
            <flux:callout variant="danger" icon="exclamation-triangle" heading="This board has stopped updating">
                <flux:callout.text>New orders may be missing. Check the connection, then reload the page.</flux:callout.text>
            </flux:callout>
        </div>
    </div>

    <div class="mb-6 flex flex-wrap gap-2" role="group" aria-label="Type of order">
        @foreach ([null, ...OrderType::cases()] as $option)
            @php($value = $option->value ?? '')
            <flux:button wire:key="type-{{ $value }}" class="h-12!" wire:click="$set('type', '{{ $value }}')" :variant="$type === $value ? 'primary' : 'outline'" aria-pressed="{{ $type === $value ? 'true' : 'false' }}">{{ $option?->label() ?? 'All' }}</flux:button>
        @endforeach
    </div>

    <div class="grid items-start gap-6 md:grid-cols-3">
        @foreach ($columns as $column)
            <section wire:key="column-{{ $column['title'] }}" aria-labelledby="column-{{ $loop->index }}">
                <flux:heading size="lg" level="2" id="column-{{ $loop->index }}">
                    {{ $column['title'] }}
                    @if ($column['next'])
                        <span class="tabular-nums">({{ $column['orders']->count() }})</span>
                    @endif
                </flux:heading>
                @unless ($column['next'])
                    <flux:text>The 12 latest</flux:text>
                @endunless

                <div class="mt-3 grid gap-4">
                    @forelse ($column['orders'] as $order)
                        <flux:card wire:key="ticket-{{ $order->id }}" class="p-4! text-zinc-800 dark:text-white">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <h3 class="text-2xl font-bold tabular-nums">{{ $order->number() }}</h3>
                                <p class="text-lg font-semibold">{{ $order->dining_table_name ?? $order->type->label() }}</p>
                            </div>
                            @if ($column['next'])
                                <p @class(['text-lg', 'font-semibold text-red-600 dark:text-red-400' => $order->isLate()])>{{ $order->timer() }}</p>
                            @endif
                            @if ($order->scheduled_for)
                                <p class="text-base">For {{ $restaurant->formatDateTime($order->scheduled_for) }}</p>
                            @endif

                            <ul class="mt-3 grid gap-3 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                                @foreach ($order->items as $item)
                                    <li>
                                        <p class="text-lg font-semibold">{{ $item->quantity }} × {{ $item->name }}</p>
                                        <p class="text-base">{{ $item->variant_name }}</p>
                                        @foreach ($item->addOns as $addOn)
                                            <p class="text-base">+ {{ $addOn->name }}</p>
                                        @endforeach
                                    </li>
                                @endforeach
                            </ul>
                            @if ($order->note)
                                <p class="mt-3 text-lg font-semibold break-words">Note: {{ $order->note }}</p>
                            @endif

                            @if ($column['next'])
                                {{-- An order for much later has a quiet button, so nobody starts it by habit. --}}
                                <flux:button
                                    class="mt-4 h-14! w-full text-lg!"
                                    :variant="$order->scheduled_for?->isAfter(now()->addHour()) ? 'outline' : 'primary'"
                                    wire:click="advance({{ $order->id }}, '{{ $column['next']->value }}')"
                                >
                                    {{ $column['action'] }}<span class="sr-only">, order {{ $order->number() }}</span>
                                </flux:button>
                            @endif
                        </flux:card>
                    @empty
                        <flux:text class="text-base">Nothing here.</flux:text>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>
</section>
