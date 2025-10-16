<?php

namespace Modules\Page\Http\Controllers\Backend;

use App\Authorizable;
use App\Http\Controllers\Controller;
use Modules\Page\Models\Page;
use Illuminate\Http\Request;
use Yajra\DataTables\DataTables;
use Modules\Page\Http\Requests\PageRequest;
use App\Trait\ModuleTrait;
use Illuminate\Support\Facades\Http;

class PagesController extends Controller
{
    protected string $exportClass = '\App\Exports\PageExport';

    use ModuleTrait {
        initializeModuleTrait as private traitInitializeModuleTrait;
    }

    public function __construct()
    {
        $this->traitInitializeModuleTrait(
            'page.title', // module title
            'pages',      // module name
            'fa-solid fa-clipboard-list' // module icon
        );
    }

    public function index(Request $request)
    {
        $filter = [
            'status' => $request->status,
        ];

        $module_action = 'List';
        $export_import = true;
        $export_columns = [
            ['value' => 'name', 'text' => ' Name']
        ];
        $export_url = route('backend.pages.export');

        return view('page::backend.pages.index', compact('module_action', 'filter', 'export_import', 'export_columns', 'export_url'));
    }

    public function bulk_action(Request $request)
    {
        $ids = explode(',', $request->rowIds);
        $actionType = $request->action_type;
        return $this->performBulkAction(Page::class, $ids, $actionType, 'Page');
    }

    public function update_status(Request $request, Page $id)
    {
        $id->update(['status' => $request->status]);
        return response()->json(['status' => true, 'message' => __('messages.status_updated_pages')]);
    }

    public function index_data(Datatables $datatable, Request $request)
    {
        $query = Page::query()->withTrashed();
        $filter = $request->filter;

        if (isset($filter['name'])) {
            $query->where('name', $filter['name']);
        }
        if (isset($filter['column_status'])) {
            $query->where('status', $filter['column_status']);
        }

        return $datatable->eloquent($query)
            ->editColumn('name', fn($data) => $data->name)
            ->addColumn('check', fn($data) =>
                '<input type="checkbox" class="form-check-input select-table-row" id="datatable-row-' . $data->id . '" name="datatable_ids[]" value="' . $data->id . '" data-type="pages" onclick="dataTableRowCheck(' . $data->id . ',this)">')
            ->addColumn('action', fn($data) =>
                view('page::backend.pages.action', compact('data')))
            ->editColumn('status', function ($row) {
                $checked = $row->status ? 'checked="checked"' : '';
                $disabled = $row->trashed() ? 'disabled' : '';
                return '
                    <div class="form-check form-switch">
                        <input type="checkbox" data-url="' . route('backend.pages.update_status', $row->id) . '"
                               data-token="' . csrf_token() . '" class="switch-status-change form-check-input"
                               id="datatable-row-' . $row->id . '" name="status" value="' . $row->id . '"
                               ' . $checked . ' ' . $disabled . '>
                    </div>
                ';
            })
            ->editColumn('updated_at', function ($data) {
                $diff = \Carbon\Carbon::now()->diffInHours($data->updated_at);
                return $diff < 25 ? $data->updated_at->diffForHumans() : $data->updated_at->isoFormat('llll');
            })
            ->rawColumns(['action', 'status', 'check'])
            ->orderColumns(['id'], '-:column $1')
            ->make(true);
    }

    public function create()
    {
        $assets = ['textarea'];
        $module_title = __('messages.add_new_page');
        return view('page::backend.pages.create', compact('assets', 'module_title'));
    }

    public function page($slug)
    {
        $data = Page::where('slug', $slug)->first();
        $navs = Page::all();
        $module_action = 'Show';
        return view('page::backend.pages.page', array_merge(compact('data', 'navs', 'module_action'), ['noLayout' => true]));
    }

    public function store(PageRequest $request)
    {
        $data = $request->all();
        Page::create($data);
        $message = trans('messages.create_form_pages');
        return redirect()->route('backend.pages.index')->with('success', $message);
    }

    public function edit($id)
    {
        $data = Page::findOrFail($id);
        $module_title = __('messages.edit_page');
        $assets = ['textarea'];
        return view('page::backend.pages.edit', compact('data', 'assets', 'module_title'));
    }

    public function update(PageRequest $request, Page $page)
    {
        $requestData = $request->all();
        $page->update($requestData);
        $message = trans('messages.update_form_pages', ['type' => 'Page']);
        return redirect()->route('backend.pages.index')->with('success', $message);
    }

    public function show($slug, Request $request)
    {
        $page = Page::where('slug', $slug)->firstOrFail();
        $currentLang = app()->getLocale();

        // LibreTranslate integration
        $translate = function ($text) use ($currentLang) {
            try {
                $response = Http::post('https://libretranslate.de/translate', [
                    'q' => $text,
                    'source' => 'auto',
                    'target' => $currentLang,
                    'format' => 'text'
                ]);

                if ($response->successful()) {
                    return $response->json()['translatedText'];
                }
            } catch (\Exception $e) {
                logger()->error('Translation failed: ' . $e->getMessage());
            }

            return $text; // fallback to original
        };

        $page->description = $translate($page->description);
        $page->name = $translate($page->name);

        return view('page::backend.pages.show', compact('page'));
    }

    public function destroy($id)
    {
        $data = Page::where('id', $id)->first();
        $data->delete();
        $message = trans('messages.delete_form_pages', ['form' => 'Page']);
        return response()->json(['message' => $message, 'status' => true], 200);
    }

    public function restore($id)
    {
        $data = Page::withTrashed()->findOrFail($id);
        $data->restore();
        $message = trans('messages.restore_form_pages', ['form' => 'Page']);
        return response()->json(['message' => $message, 'status' => true], 200);
    }

    public function forceDelete($id)
    {
        $data = Page::withTrashed()->findOrFail($id);
        $data->forceDelete();
        $message = trans('messages.permanent_delete_form_pages', ['form' => 'Page']);
        return response()->json(['message' => $message, 'status' => true], 200);
    }
}
