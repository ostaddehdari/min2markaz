<?php

namespace App\Http\Controllers;

use App\Models\ReportReferenceTable;
use App\Services\ReportDataModel;
use App\Services\ReportTableImportService;
use App\Support\Audit;
use App\Support\CounselorPrivacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReportReferenceTableController extends Controller
{
    private function centre(Request $request, ?ReportReferenceTable $table = null): int
    {
        $id = $table?->centre_id ?? ($request->user()->isSuperAdmin()
            ? (int) $request->input('centre_id', $request->user()->centre_id)
            : (int) $request->user()->centre_id);

        abort_unless(
            $request->user()->hasPermission('tests.manage')
            && ! CounselorPrivacy::isCounselor($request->user())
            && $id
            && ($request->user()->isSuperAdmin() || (int) $request->user()->centre_id === (int) $id),
            403
        );

        return (int) $id;
    }

    public function index(Request $request)
    {
        $centreId = $this->centre($request);
        $request->validate(['q' => 'nullable|string|max:100']);
        $tables = ReportReferenceTable::where('centre_id', $centreId)
            ->when($request->filled('q'), fn ($query) => $query->where(
                fn ($nested) => $nested->where('title', 'like', '%'.$request->input('q').'%')
                    ->orWhere('name', 'like', '%'.$request->input('q').'%')
            ))
            ->latest('updated_at')->limit(100)->get()
            ->map(fn ($table) => [
                'public_id' => $table->public_id, 'name' => $table->name, 'title' => $table->title,
                'description' => $table->description, 'revision' => $table->revision,
                'rows_count' => count($table->rows), 'columns_count' => count($table->columns),
                'updated_at' => $table->updated_at,
            ]);

        return response()->json(['tables' => $tables])->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, ReportReferenceTable $table)
    {
        $this->centre($request, $table);

        return response()->json([
            'table' => $this->payload($table),
            'versions' => DB::table('report_reference_table_versions')->where('reference_table_id', $table->id)
                ->latest('revision')->limit(100)->get(['revision', 'created_at']),
        ])->header('Cache-Control', 'no-store');
    }

    public function import(Request $request, ReportTableImportService $parser)
    {
        $this->centre($request);
        $request->validate(['file' => 'required|file|max:5120|mimes:csv,json,xlsx']);

        return response()->json($parser->parse($request->file('file')))->header('Cache-Control', 'no-store');
    }

    public function save(Request $request, ?ReportReferenceTable $table = null)
    {
        $centreId = $this->centre($request, $table);
        $data = $request->validate([
            'name' => ['required', 'regex:/^[A-Za-z][A-Za-z0-9_]{0,40}$/'],
            'title' => 'required|string|max:150', 'description' => 'nullable|string|max:3000',
            'columns' => 'required|array|list|min:1|max:40',
            'columns.*.key' => ['required', 'regex:/^[A-Za-z][A-Za-z0-9_]{0,40}$/'],
            'columns.*.title' => 'required|string|max:100',
            'columns.*.type' => 'required|in:text,number,boolean,date,json',
            'columns.*.required' => 'boolean', 'columns.*.unique' => 'boolean',
            'rows' => 'present|array|list|max:2000', 'rows.*' => 'array|max:40',
            'revision' => [$table ? 'required' : 'nullable', 'integer'],
        ]);
        abort_if(ReportReferenceTable::where('centre_id', $centreId)->where('name', $data['name'])
            ->when($table, fn ($query) => $query->where('id', '!=', $table->id))->exists(), 422, 'نام جدول در کتابخانه این مرکز تکراری است.');
        app(ReportDataModel::class)->validate([
            'data_tables' => [[
                'name' => $data['name'], 'title' => $data['title'],
                'columns' => $data['columns'], 'rows' => $data['rows'],
            ]],
            'relations' => [], 'inputs' => [], 'scripts' => [], 'script' => '', 'blocks' => [],
        ]);

        $table = DB::transaction(function () use ($request, $table, $centreId, $data) {
            if ($table) {
                $table = ReportReferenceTable::whereKey($table->id)->lockForUpdate()->firstOrFail();
                abort_unless($table->revision === (int) $data['revision'], 409, 'جدول در صفحه دیگری تغییر کرده است.');
                $table->update([
                    'name' => $data['name'], 'title' => $data['title'],
                    'description' => $data['description'] ?? null, 'columns' => $data['columns'],
                    'rows' => $data['rows'], 'revision' => $table->revision + 1,
                ]);
            } else {
                $table = ReportReferenceTable::create([
                    'public_id' => (string) Str::uuid(), 'centre_id' => $centreId,
                    'name' => $data['name'], 'title' => $data['title'],
                    'description' => $data['description'] ?? null, 'columns' => $data['columns'],
                    'rows' => $data['rows'], 'revision' => 1, 'created_by' => $request->user()->id,
                ]);
            }
            DB::table('report_reference_table_versions')->insert([
                'reference_table_id' => $table->id, 'revision' => $table->revision,
                'title' => $table->title, 'columns' => json_encode($table->columns, JSON_UNESCAPED_UNICODE),
                'rows' => json_encode($table->rows, JSON_UNESCAPED_UNICODE), 'created_at' => now(),
            ]);

            return $table;
        });
        Audit::record('ذخیره جدول مرجع گزارش', $request, 'info', [
            'table_id' => $table->public_id, 'revision' => $table->revision,
        ], null, 'report_reference_table.saved');

        return response()->json(['table' => $this->payload($table)]);
    }

    public function destroy(Request $request, ReportReferenceTable $table)
    {
        $this->centre($request, $table);
        $publicId = $table->public_id;
        $table->delete();
        Audit::record('حذف جدول مرجع گزارش', $request, 'info', ['table_id' => $publicId], null, 'report_reference_table.deleted');

        return response()->json(['deleted' => true]);
    }

    private function payload(ReportReferenceTable $table): array
    {
        return [
            'public_id' => $table->public_id, 'name' => $table->name, 'title' => $table->title,
            'description' => $table->description, 'revision' => $table->revision,
            'columns' => $table->columns, 'rows' => $table->rows,
        ];
    }
}
