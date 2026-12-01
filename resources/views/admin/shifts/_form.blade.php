<x-ajax-form :action="$action" :method="$method" class="space-y-4" :reload="true">
    <div class="grid gap-4 sm:grid-cols-3">
        <x-input name="name" :label="__('Name')" :value="$shift->name" required class="sm:col-span-3" />
        <x-input name="start_time" type="time" :label="__('Start time')" :value="$shift->start_time" required />
        <x-input name="end_time" type="time" :label="__('End time')" :value="$shift->end_time" required :help="__('Earlier than start = overnight shift.')" />
        <x-input name="grace_minutes" type="number" min="0" :label="__('Grace (minutes)')" :value="$shift->grace_minutes" required />
        <x-input name="expected_minutes" type="number" min="30" :label="__('Expected work (minutes)')" :value="$shift->expected_minutes" required />
        <x-input name="break_minutes" type="number" min="0" :label="__('Break (minutes)')" :value="$shift->break_minutes" required />
        <x-input name="overtime_threshold_minutes" type="number" min="0" :label="__('Overtime after (+minutes)')" :value="$shift->overtime_threshold_minutes" required />
        <x-input name="min_work_minutes" type="number" min="0" :label="__('Minimum for full day (min)')" :value="$shift->min_work_minutes" required />
        <x-input name="half_day_minutes" type="number" min="0" :label="__('Half-day threshold (min)')" :value="$shift->half_day_minutes" required />
    </div>
    <fieldset>
        <legend class="label">{{ __('Weekly off days') }}</legend>
        <div class="flex flex-wrap gap-3">
            @foreach (\App\Models\Shift::DAY_NAMES as $day => $name)
                <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="weekly_off_days[]" value="{{ $day }}" @checked(in_array($day, array_map('intval', $shift->weekly_off_days ?? []), true)) class="size-4 rounded border-slate-300 text-brand-600">{{ __($name) }}</label>
            @endforeach
        </div>
    </fieldset>
    <div class="flex flex-wrap gap-6">
        <x-checkbox name="is_overnight" :label="__('Overnight shift')" :checked="$shift->is_overnight" />
        <x-checkbox name="is_default" :label="__('Company default')" :checked="$shift->is_default" />
        <x-checkbox name="is_active" :label="__('Active')" :checked="$shift->is_active" />
    </div>
    <div class="flex justify-end"><x-submit>{{ __('Save shift') }}</x-submit></div>
</x-ajax-form>
