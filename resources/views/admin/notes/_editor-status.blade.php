{{-- Autosave status of the note editor (Figma states board: Saving… / Saved / Couldn't save · Retry). --}}
<span data-editor-status data-status="idle" role="status" class="group/status inline-flex min-w-0 items-center gap-2">
    <span aria-hidden="true" class="hidden group-data-[status=saved]/status:inline group-data-[status=saving]/status:inline group-data-[status=error]/status:inline">·</span>
    <span class="hidden items-center gap-1 group-data-[status=saving]/status:inline-flex">
        <x-ui.icon name="loader" size="14" class="motion-safe:animate-spin" />
        {{ __('Saving…') }}
    </span>
    <span class="hidden items-center gap-1 text-xs/4 font-semibold tracking-[0.2px] text-fg-success group-data-[status=saved]/status:inline-flex">
        <x-ui.icon name="check-circle" size="14" />
        {{ __('Saved') }}
    </span>
    <span class="hidden items-center gap-1 text-xs/4 font-semibold tracking-[0.2px] text-fg-danger group-data-[status=error]/status:inline-flex">
        <x-ui.icon name="alert-triangle" size="14" />
        {{ __('Couldn’t save') }}
        <button type="button" data-editor-retry class="text-fg-brand underline underline-offset-2">{{ __('Retry') }}</button>
    </span>
</span>
