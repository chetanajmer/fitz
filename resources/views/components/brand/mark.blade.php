{{-- The Fitnix mark: the forward-leaning F of the brand logo (App\Support\BrandMark). Uses currentColor. --}}
<svg viewBox="{{ \App\Support\BrandMark::VIEW_BOX }}" fill="currentColor" aria-hidden="true" {{ $attributes->merge(['class' => 'size-6']) }}>
    @foreach (\App\Support\BrandMark::PATHS as $d)
        <path d="{{ $d }}" />
    @endforeach
</svg>
