{{-- Daily attendance card. $state comes from App\Support\AttendanceCardState. --}}
<section class="honeycomb-dark relative overflow-hidden rounded-[1.75rem] bg-ink-950 text-white shadow-[0_24px_60px_-24px_rgba(10,14,22,0.6)]"
    x-data="attendanceCard({
        state: @js($state),
        serverNow: '{{ now()->toIso8601String() }}',
        timezone: '{{ setting('company.timezone', 'Asia/Dhaka') }}',
        statusUrl: '{{ route('my.attendance.status') }}',
        signInUrl: '{{ route('my.attendance.sign-in') }}',
        signOutUrl: '{{ route('my.attendance.sign-out') }}',
    })" aria-labelledby="attendance-card-title">
    <div class="pointer-events-none absolute -top-24 -right-24 size-72 rounded-full bg-brand-400/25 blur-3xl"></div>
    <div class="pointer-events-none absolute -bottom-32 -left-20 size-72 rounded-full bg-brand-500/10 blur-3xl"></div>

    <div class="relative p-5 sm:p-6">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 id="attendance-card-title" class="eyebrow text-brand-300">{{ __("Today's Attendance") }}</h2>
                <p class="mt-2 font-display text-[2.75rem] leading-none font-extrabold tracking-tight tabular-nums sm:text-5xl" x-text="clock" aria-live="off">--:--:--</p>
                <p class="mt-2 text-sm font-semibold text-ink-300" x-text="date"></p>
            </div>
            <button type="button" class="grid size-10 place-items-center rounded-xl bg-white/[0.07] text-ink-200 transition hover:bg-white/15 hover:text-white" x-on:click="refresh()" :disabled="busy" aria-label="{{ __('Refresh network status') }}">
                <x-icon name="refresh" class="size-[18px]" x-bind:class="busy && 'animate-spin'" />
            </button>
        </div>

        <div class="mt-4 flex flex-wrap gap-2 text-xs font-bold">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/[0.07] px-3 py-1.5 text-ink-100" x-show="state.office"><x-icon name="building" class="size-3.5 text-brand-300" /><span x-text="state.office"></span></span>
            <template x-if="state.shift">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/[0.07] px-3 py-1.5 text-ink-100"><x-icon name="clock" class="size-3.5 text-brand-300" /><span x-text="`${state.shift.name} · ${state.shift.start} – ${state.shift.end}`"></span></span>
            </template>
            <template x-if="!state.shift"><span class="rounded-full bg-orange-500/20 px-3 py-1.5 text-orange-200">{{ __('No shift assigned') }}</span></template>
        </div>

        {{-- Network status --}}
        <div class="mt-5 flex items-center gap-3 rounded-2xl p-3 ring-1"
            :class="{
                'bg-emerald-400/10 ring-emerald-400/25': state.network.color === 'green',
                'bg-red-400/10 ring-red-400/25': state.network.color === 'red',
                'bg-brand-400/10 ring-brand-400/25': state.network.color === 'amber',
            }" role="status">
            <span class="relative grid size-10 shrink-0 place-items-center">
                <span class="absolute inset-0 rounded-full opacity-40" :class="{ 'animate-ping bg-emerald-400/40': state.network.color === 'green' }"></span>
                <span class="hex grid size-10 place-items-center"
                    :class="{ 'bg-emerald-400 text-ink-950': state.network.color === 'green', 'bg-red-400 text-ink-950': state.network.color === 'red', 'bg-brand-400 text-ink-950': state.network.color === 'amber' }">
                    <x-icon name="wifi" class="size-5" />
                </span>
            </span>
            <div class="min-w-0 text-sm">
                <p class="font-bold text-white" x-text="state.network.label"></p>
                <p class="truncate text-xs text-ink-300" x-show="state.network.name" x-text="state.network.name"></p>
                <p class="text-xs font-semibold text-sky-300" x-show="state.exception" x-text="state.exception"></p>
            </div>
        </div>

        {{-- Times --}}
        <dl class="mt-4 grid grid-cols-3 divide-x divide-white/[0.07] rounded-2xl bg-white/[0.04] py-3 text-center ring-1 ring-white/[0.06]">
            <div>
                <dt class="text-[11px] font-bold tracking-wider text-ink-400 uppercase">{{ __('In') }}</dt>
                <dd class="mt-1 font-display text-lg font-bold tabular-nums" x-text="state.attendance?.sign_in ?? '—'"></dd>
            </div>
            <div>
                <dt class="text-[11px] font-bold tracking-wider text-ink-400 uppercase">{{ __('Out') }}</dt>
                <dd class="mt-1 font-display text-lg font-bold tabular-nums" x-text="state.attendance?.sign_out ?? '—'"></dd>
            </div>
            <div>
                <dt class="text-[11px] font-bold tracking-wider text-ink-400 uppercase">{{ __('Worked') }}</dt>
                <dd class="mt-1 font-display text-lg font-bold text-brand-300 tabular-nums" x-text="state.attendance?.worked ?? '0h 00m'"></dd>
            </div>
        </dl>

        <div class="mt-3 flex min-h-6 flex-wrap items-center gap-1.5 text-xs" x-show="state.attendance">
            <span class="badge" :class="`badge-${state.attendance?.status_color}`" x-text="state.attendance?.status"></span>
            <span class="badge badge-amber" x-show="state.attendance?.is_late" x-text="`{{ __('Late by') }} ${state.attendance?.late_minutes} {{ __('min') }}`"></span>
            <span class="badge badge-orange" x-show="state.attendance?.early_minutes > 0" x-text="`{{ __('Left early by') }} ${state.attendance?.early_minutes} {{ __('min') }}`"></span>
            <span class="badge badge-purple" x-show="state.attendance?.overtime_minutes > 0" x-text="`{{ __('Overtime eligible') }} ${state.attendance?.overtime_minutes} {{ __('min') }}`"></span>
        </div>

        {{-- Actions --}}
        <div class="mt-4 grid grid-cols-2 gap-3">
            <button type="button" class="group flex min-h-[4.25rem] items-center justify-center gap-2 rounded-2xl bg-brand-400 font-display text-lg font-extrabold text-ink-950 shadow-[var(--shadow-honey)] transition hover:bg-brand-300 active:translate-y-px disabled:cursor-not-allowed disabled:bg-white/10 disabled:text-ink-500 disabled:shadow-none"
                x-on:click="act('sign-in')" :disabled="busy || !state.can_sign_in" :aria-disabled="!state.can_sign_in">
                <x-icon name="check" class="size-5" /> {{ __('Sign In') }}
            </button>
            <button type="button" class="flex min-h-[4.25rem] items-center justify-center gap-2 rounded-2xl bg-white font-display text-lg font-extrabold text-ink-950 transition hover:bg-ink-100 active:translate-y-px disabled:cursor-not-allowed disabled:bg-white/10 disabled:text-ink-500"
                x-on:click="act('sign-out')" :disabled="busy || !state.can_sign_out" :aria-disabled="!state.can_sign_out">
                <x-icon name="logout" class="size-5" /> {{ __('Sign Out') }}
            </button>
        </div>
        <p class="mt-3 text-center text-xs text-ink-400" x-show="!state.can_sign_in && !state.can_sign_out && state.network.status !== 'authorized' && !state.exception">
            {{ __('Attendance actions work only on an authorized office network. Everything else works anywhere.') }}
        </p>
    </div>
</section>
