{{-- Daily attendance card. $state comes from App\Support\AttendanceCardState. --}}
<section class="card overflow-hidden"
    x-data="attendanceCard({
        state: @js($state),
        serverNow: '{{ now()->toIso8601String() }}',
        timezone: '{{ setting('company.timezone', 'Asia/Dhaka') }}',
        statusUrl: '{{ route('my.attendance.status') }}',
        signInUrl: '{{ route('my.attendance.sign-in') }}',
        signOutUrl: '{{ route('my.attendance.sign-out') }}',
    })" aria-labelledby="attendance-card-title">
    <div class="bg-gradient-to-br from-brand-600 to-indigo-700 p-5 text-white sm:p-6">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 id="attendance-card-title" class="text-sm font-medium text-white/80">{{ __("Today's Attendance") }}</h2>
                <p class="mt-1 text-4xl font-semibold tabular-nums tracking-tight sm:text-5xl" x-text="clock" aria-live="off">--:--:--</p>
                <p class="mt-1 text-sm text-white/80" x-text="date"></p>
            </div>
            <button type="button" class="rounded-xl bg-white/10 p-2 hover:bg-white/20" x-on:click="refresh()" :disabled="busy" aria-label="{{ __('Refresh network status') }}">
                <x-icon name="refresh" class="size-5" x-bind:class="busy && 'animate-spin'" />
            </button>
        </div>
        <div class="mt-4 flex flex-wrap gap-2 text-xs">
            <span class="rounded-full bg-white/15 px-3 py-1" x-show="state.office" x-text="state.office"></span>
            <template x-if="state.shift">
                <span class="rounded-full bg-white/15 px-3 py-1" x-text="`${state.shift.name}: ${state.shift.start} – ${state.shift.end}`"></span>
            </template>
            <template x-if="!state.shift"><span class="rounded-full bg-amber-400/30 px-3 py-1">{{ __('No shift assigned') }}</span></template>
        </div>
    </div>

    <div class="space-y-5 p-5 sm:p-6">
        <div class="flex items-center gap-3 rounded-2xl border p-3"
            :class="{
                'border-emerald-200 bg-emerald-50 dark:border-emerald-500/20 dark:bg-emerald-500/10': state.network.color === 'green',
                'border-red-200 bg-red-50 dark:border-red-500/20 dark:bg-red-500/10': state.network.color === 'red',
                'border-amber-200 bg-amber-50 dark:border-amber-500/20 dark:bg-amber-500/10': state.network.color === 'amber',
            }" role="status">
            <x-icon name="wifi" class="size-6 shrink-0" x-bind:class="{ 'text-emerald-600': state.network.color === 'green', 'text-red-600': state.network.color === 'red', 'text-amber-600': state.network.color === 'amber' }" />
            <div class="min-w-0 text-sm">
                <p class="font-semibold text-slate-900 dark:text-white" x-text="state.network.label"></p>
                <p class="text-xs muted" x-show="state.network.name" x-text="state.network.name"></p>
                <p class="text-xs font-medium text-blue-700 dark:text-blue-300" x-show="state.exception" x-text="state.exception"></p>
            </div>
        </div>

        <dl class="grid grid-cols-3 gap-3 text-center">
            <div class="rounded-2xl bg-slate-50 p-3 dark:bg-slate-800/60">
                <dt class="text-xs muted">{{ __('Sign In') }}</dt>
                <dd class="mt-1 text-sm font-semibold tabular-nums text-slate-900 dark:text-white" x-text="state.attendance?.sign_in ?? '—'"></dd>
            </div>
            <div class="rounded-2xl bg-slate-50 p-3 dark:bg-slate-800/60">
                <dt class="text-xs muted">{{ __('Sign Out') }}</dt>
                <dd class="mt-1 text-sm font-semibold tabular-nums text-slate-900 dark:text-white" x-text="state.attendance?.sign_out ?? '—'"></dd>
            </div>
            <div class="rounded-2xl bg-slate-50 p-3 dark:bg-slate-800/60">
                <dt class="text-xs muted">{{ __('Worked') }}</dt>
                <dd class="mt-1 text-sm font-semibold tabular-nums text-slate-900 dark:text-white" x-text="state.attendance?.worked ?? '0h 00m'"></dd>
            </div>
        </dl>

        <div class="flex flex-wrap items-center gap-2 text-xs" x-show="state.attendance">
            <span class="badge" :class="`badge-${state.attendance?.status_color}`" x-text="state.attendance?.status"></span>
            <span class="badge badge-amber" x-show="state.attendance?.is_late" x-text="`{{ __('Late by') }} ${state.attendance?.late_minutes} {{ __('min') }}`"></span>
            <span class="badge badge-orange" x-show="state.attendance?.early_minutes > 0" x-text="`{{ __('Left early by') }} ${state.attendance?.early_minutes} {{ __('min') }}`"></span>
            <span class="badge badge-purple" x-show="state.attendance?.overtime_minutes > 0" x-text="`{{ __('Overtime eligible') }} ${state.attendance?.overtime_minutes} {{ __('min') }}`"></span>
        </div>

        <div class="grid grid-cols-2 gap-3">
            <button type="button" class="btn btn-success min-h-16 rounded-2xl text-base" x-on:click="act('sign-in')" :disabled="busy || !state.can_sign_in" :aria-disabled="!state.can_sign_in">
                <x-icon name="check" class="size-5" /> {{ __('Sign In') }}
            </button>
            <button type="button" class="btn btn-danger min-h-16 rounded-2xl text-base" x-on:click="act('sign-out')" :disabled="busy || !state.can_sign_out" :aria-disabled="!state.can_sign_out">
                <x-icon name="logout" class="size-5" /> {{ __('Sign Out') }}
            </button>
        </div>
        <p class="text-center text-xs muted" x-show="!state.can_sign_in && !state.can_sign_out && state.network.status !== 'authorized' && !state.exception">
            {{ __('Attendance actions are only available on an authorized office network. You can still use every other feature.') }}
        </p>
    </div>
</section>
