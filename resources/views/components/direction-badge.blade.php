@blaze

{{-- Shows which way a personal debt goes: I borrowed (I owe) or I lent (owed to me). --}}
@props(['direction'])

@php
    $isReceivable = $direction === \App\Enums\DebtDirection::OwedToMe;
@endphp

<span {{ $attributes->class([
    'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 ring-inset',
    'bg-warning/10 text-warning ring-warning/20' => $isReceivable,
    'bg-surface-2 text-muted ring-line' => ! $isReceivable,
]) }}>
    <flux:icon :name="$isReceivable ? 'arrow-up-right' : 'arrow-down-left'" variant="micro" class="size-3" />
    {{ $direction->label() }}
</span>
