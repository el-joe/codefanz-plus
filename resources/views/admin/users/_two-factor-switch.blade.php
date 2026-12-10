{{-- Per-user two-factor switch (admin.users.two-factor.update): on = required at next sign-in, off = exempt and cleared. --}}
@can('resetTwoFactor', $user)
    <form method="POST" action="{{ route('admin.users.two-factor.update', $user) }}"
          @if ($user->requiresTwoFactor()) data-confirm="{{ __('Turn off two-factor for :name? Their current setup is cleared.', ['name' => $user->name]) }}" data-confirm-label="{{ __('Turn off') }}" @endif>
        @csrf
        @method('PUT')
        <input type="hidden" name="required" value="{{ $user->requiresTwoFactor() ? 0 : 1 }}">
        <button type="submit" role="switch" aria-checked="{{ $user->requiresTwoFactor() ? 'true' : 'false' }}"
                aria-label="{{ __('Two-factor required for :name', ['name' => $user->name]) }}"
                class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors focus-visible:outline-2 {{ $user->requiresTwoFactor() ? 'bg-brand' : 'bg-line-strong' }}">
            <span class="inline-block size-5 rounded-full bg-surface shadow transition-transform {{ $user->requiresTwoFactor() ? 'translate-x-5.5 rtl:-translate-x-5.5' : 'translate-x-0.5 rtl:-translate-x-0.5' }}"></span>
        </button>
    </form>
@endcan
