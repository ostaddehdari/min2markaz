<tr class="ct-category-row" data-category-id="{{ $category->id }}" data-search="{{ mb_strtolower($category->name) }}">
    <td><div class="ct-category-name" style="--ct-depth:{{ min(12, $depth) }}"><i class="ki-filled {{ $category->is_general ? 'ki-home-2' : 'ki-folder' }}"></i><strong>{{ $category->name }}</strong>@if($category->is_general)<span class="ct-pill">پیش‌فرض</span>@endif <small>({{ $topics->where('category_id', $category->id)->count() }} موضوع)</small></div></td>
    <td colspan="3"><span class="ct-drop-hint">برای انتقال موضوع، اینجا رها کنید</span></td>
    <td><div class="ct-actions">
        @if($canManage)
            <button type="button" class="ct-link" data-new-topic data-parent="{{ $category->id }}">+ موضوع</button>
            <button type="button" class="ct-link" data-new-category data-parent="{{ $category->id }}">+ زیردسته</button>
            @unless($category->is_general)
                <button type="button" class="ct-link" data-edit-category="{{ $category->id }}">ویرایش</button>
                <form method="POST" action="{{ route('centres.operations.category.delete', [$centre, $category->id]) }}" data-confirm="دسته «{{ $category->name }}» حذف شود؟ موضوعات به «عمومی» منتقل می‌شوند و زیردسته‌ها به یک سطح بالاتر می‌روند.">@csrf @method('DELETE')<button type="submit" class="ct-link ct-link-danger">حذف</button></form>
            @endunless
        @endif
    </div></td>
</tr>
@foreach($topics->where('category_id', $category->id) as $topic)
<tr class="ct-topic-row" data-topic-id="{{ $topic->id }}" data-topic-category="{{ $category->id }}" data-search="{{ mb_strtolower($topic->name.' '.$category->name) }}" data-inactive="{{ $topic->is_active ? '0' : '1' }}" @if($canManage) draggable="true" @endif>
    <td><div class="ct-topic-name" style="--ct-depth:{{ min(12, $depth) }}"><span class="ct-grip" aria-hidden="true">⋮⋮</span><span class="ct-topic-dot" style="--topic-color:{{ $topic->color }}"></span>{{ $topic->name }}</div></td>
    <td><strong>{{ number_format($topic->price) }}</strong> <small>ریال</small></td>
    <td><span class="ct-time">{{ $topic->session_minutes }} دقیقه</span><small>+ {{ $topic->break_minutes }} دقیقه استراحت</small><div class="ct-modes">@foreach((json_decode($topic->allowed_modes ?: '[]', true) ?: []) as $mode)<span>{{ ['in_person'=>'حضوری','phone'=>'تلفنی','video'=>'ویدیویی','online'=>'آنلاین قدیمی'][$mode] ?? $mode }}</span>@endforeach</div></td>
    <td><span class="ct-status {{ $topic->is_active ? 'is-active' : 'is-inactive' }}">{{ $topic->is_active ? 'فعال' : 'غیرفعال' }}</span></td>
    <td><div class="ct-actions">@if($canManage)
        <button type="button" class="ct-link" data-edit-topic="{{ $topic->id }}">ویرایش</button>
        <form method="POST" action="{{ route('centres.operations.topic.delete', [$centre, $topic->id]) }}" data-confirm="موضوع «{{ $topic->name }}» بایگانی شود؟ سوابق آن حفظ می‌شود.">@csrf @method('DELETE')<button type="submit" class="ct-link ct-link-danger">حذف</button></form>
    @endif</div></td>
</tr>
@endforeach
@foreach($categories->where('parent_id', $category->id) as $child)
    @include('centres.partials.topic-category-row', ['category' => $child, 'depth' => $depth+1])
@endforeach
