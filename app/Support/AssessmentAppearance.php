<?php

namespace App\Support;

final class AssessmentAppearance
{
    public static function rules(string $prefix): array
    {
        return [
            $prefix => 'nullable|array:background,surface,text,accent,button,button_text,option_background,option_text,background_image,effect',
            ...collect(['background', 'surface', 'text', 'accent', 'button', 'button_text', 'option_background', 'option_text'])
                ->mapWithKeys(fn ($key) => [$prefix.'.'.$key => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/']])->all(),
            $prefix.'.background_image' => 'nullable|url:http,https|max:1000',
            $prefix.'.effect' => 'nullable|in:none,fade,slide,zoom',
        ];
    }

    public static function layoutRules(string $key): array
    {
        return [$key => 'nullable|in:stack,row_mobile_two'];
    }
}
