<div class="ensha-rich-field" data-rich-editor>
    <label for="rich-{{ $field }}">{{ $label }}</label>
    <div class="ensha-rich-toolbar" role="toolbar" aria-label="ویرایش {{ $label }}">
        <button type="button" data-rich-command="bold" title="پررنگ"><strong>ب</strong></button>
        <button type="button" data-rich-command="italic" title="کج"><em>ک</em></button>
        <button type="button" data-rich-command="formatBlock" data-rich-value="p">پاراگراف</button>
        <button type="button" data-rich-command="formatBlock" data-rich-value="h3">تیتر</button>
        <button type="button" data-rich-command="insertUnorderedList">فهرست</button>
        <button type="button" data-rich-link>پیوند</button>
    </div>
    <div id="rich-{{ $field }}" class="ensha-rich-content" contenteditable="true" role="textbox" aria-multiline="true" aria-label="{{ $label }}">{!! \App\Support\SafeProfileHtml::clean(old($field,$user->staffProfile?->{$field})) !!}</div>
    <textarea name="{{ $field }}" hidden>{{ old($field,$user->staffProfile?->{$field}) }}</textarea>
</div>
