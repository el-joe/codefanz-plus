{{--
    Figma "Color Swatch" (138:93) radio group: 9 note colours, selected = brand ring + check, colour name as label
    (colour is never the only signal). $name (radio name), $size 'sm' (28px hit, Group Picker) | 'md' (36px), $selected
--}}
@php($small = ($size ?? 'md') === 'sm')
<fieldset data-swatches class="min-w-0">
    <legend class="sr-only">{{ __('Group color') }}</legend>
    <div class="{{ $class ?? 'flex flex-wrap items-center gap-0.5' }}">
        @foreach (\App\Enums\NoteColor::cases() as $option)
            <label title="{{ $option->label() }}" class="group/sw relative flex {{ $small ? 'size-7' : 'size-9' }} cursor-pointer items-center justify-center rounded-full">
                <input type="radio" name="{{ $name }}" value="{{ $option->value }}" class="sr-only" @checked(($selected ?? 'default') === $option->value)>
                <span class="sr-only">{{ $option->label() }}</span>
                <span data-note-tone="{{ $option->value }}" aria-hidden="true"
                      class="flex {{ $small ? 'size-[22px]' : 'size-7' }} items-center justify-center rounded-full border border-note-swatch-ring bg-(--note-dot) text-(--note-check) group-has-checked/sw:outline-2 group-has-checked/sw:outline-offset-2 group-has-checked/sw:outline-line-brand group-has-focus-visible/sw:outline-2 group-has-focus-visible/sw:outline-offset-2 group-has-focus-visible/sw:outline-line-focus">
                    <x-ui.icon name="check" size="{{ $small ? 12 : 16 }}" class="hidden group-has-checked/sw:block" />
                </span>
            </label>
        @endforeach
    </div>
</fieldset>
