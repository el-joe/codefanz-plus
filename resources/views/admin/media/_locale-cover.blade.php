{{-- Optional per-language cover: one select per active non-default language, submitted as $name[code].
     An empty choice keeps the default cover for that language. Expects $images, $selected (code => id) and $form. --}}
@foreach (\App\Models\Language::alternates() as $code => $language)
    <x-ui.select :name="$name.'['.$code.']'" :form="$form" :id="$name.'-'.$code"
                 :label="__(':language version (optional)', ['language' => $language['native_name']])"
                 :value="old($name.'.'.$code, $selected[$code] ?? null)"
                 :placeholder="__('Same as the default image')"
                 :options="$images->mapWithKeys(fn ($image) => [$image->id => $image->original_name])->all()"
                 :helper="__('Shown on the :language site instead of the default image.', ['language' => $language['native_name']])" />
@endforeach
