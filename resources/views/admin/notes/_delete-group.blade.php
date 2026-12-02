{{-- Figma "Delete group" confirm (158:3944): 420px, danger icon, the group name and how many notes become ungrouped. --}}
<dialog data-delete-group role="alertdialog" aria-labelledby="delete-group-title" aria-describedby="delete-group-description"
        class="m-auto w-[min(420px,calc(100%-2rem))] rounded-2xl border border-line bg-surface-raised p-5 text-fg shadow-xl backdrop:bg-[rgb(10_13_23/0.48)]">
    <span class="flex size-10 items-center justify-center rounded-full bg-danger-subtle text-fg-danger" aria-hidden="true"><x-ui.icon name="trash" size="20" /></span>
    <h2 id="delete-group-title" data-delete-title dir="auto" class="mt-3 text-lg/[26px] font-semibold"></h2>
    <p id="delete-group-description" data-delete-description class="mt-1 text-sm/[22px] text-fg-secondary"></p>
    <div class="mt-5 flex justify-end gap-2">
        <x-ui.button type="button" variant="secondary" size="sm" data-delete-cancel>{{ __('Cancel') }}</x-ui.button>
        <x-ui.button type="button" variant="danger" size="sm" data-delete-confirm>{{ __('Delete') }}</x-ui.button>
    </div>
</dialog>
