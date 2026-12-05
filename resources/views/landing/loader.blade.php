{{-- Splash screen: the three strokes of the Fitnix F slide in along the logo's slant, the wordmark rises, and
     landing.js wipes the screen away on the same diagonal (an orange band trails the dark panel).
     Shown only with JS and full motion; a CSS failsafe hides it after 4 s if landing.js never runs. --}}
<div data-lp-loader class="lp-loader fixed inset-0 z-[90]" aria-hidden="true">
    <div data-lp-splash-band class="lp-splash-layer bg-gym-orange" style="--w: 0"></div>

    <div data-lp-splash-panel style="--w: 0" class="lp-splash-layer flex flex-col items-center justify-center overflow-hidden lp-splash-panel-bg text-gym-white">
        {{-- Speed streaks running along the F's diagonal --}}
        <div class="lp-splash-streaks">
            @foreach ([[12, 0, 38], [31, 0.5, 22], [54, 0.2, 46], [72, 0.8, 30], [88, 0.35, 18]] as [$top, $delay, $width])
                <span style="top: {{ $top }}%; width: {{ $width }}%; animation-delay: {{ $delay }}s"></span>
            @endforeach
        </div>

        <div data-lp-splash-mark class="lp-splash-mark relative">
            <span class="lp-splash-glow"></span>
            <svg viewBox="{{ \App\Support\BrandMark::VIEW_BOX }}" class="relative size-32 text-gym-orange sm:size-44" fill="currentColor">
                @foreach (\App\Support\BrandMark::PATHS as $i => $d)
                    <path class="lp-splash-stroke" style="--i: {{ $i }}" d="{{ $d }}" />
                @endforeach
            </svg>
        </div>

        <p class="lp-splash-word font-display mt-6 flex text-5xl leading-none tracking-wide uppercase sm:text-6xl" aria-label="Fitnix">
            @foreach (str_split('FITNIX') as $i => $letter)
                <span style="--i: {{ $i }}" class="{{ $i >= 3 ? 'text-gym-orange' : '' }}">{{ $letter }}</span>
            @endforeach
        </p>
        <p class="lp-splash-tag lp-mono mt-3 text-[0.65rem] text-gym-white/55">Gym management · made for India</p>

        <div class="lp-splash-tag mt-10 w-56">
            <div class="h-0.5 overflow-hidden bg-white/10"><div data-lp-loader-bar class="lp-loader-bar h-full origin-left bg-gym-orange"></div></div>
            <p class="lp-mono mt-2 flex justify-between text-[0.65rem] text-gym-white/55"><span data-lp-loader-status>Warming up</span><span><span data-lp-loader-count>0</span>%</span></p>
        </div>
    </div>
</div>
