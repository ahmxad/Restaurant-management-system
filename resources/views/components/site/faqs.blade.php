@props(['faqs'])

<div {{ $attributes->class('border-t border-current/25') }}>
    @foreach ($faqs as $faq)
        <details class="group border-b border-current/25">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-6 py-5 text-xl font-semibold [&::-webkit-details-marker]:hidden">
                {{ $faq->question }}
                <flux:icon.plus class="size-6 shrink-0 transition duration-200 group-open:rotate-45" />
            </summary>
            <p class="max-w-[62ch] pb-6 text-lg leading-relaxed">{{ $faq->answer }}</p>
        </details>
    @endforeach
</div>
