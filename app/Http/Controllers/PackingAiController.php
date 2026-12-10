<?php

namespace App\Http\Controllers;

use App\Jobs\ConvertPackingList;
use App\Models\PackingAiRun;
use App\Models\SalesDocument;
use App\Support\Packing\PackingAi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * «AI ilə düzəlt» on a packing list: the manufacturer's files go to the queue, the page asks for the run's state until
 * it is done; the table made can be taken back to what it was. AJAX answers are 200 {ok, …}.
 */
class PackingAiController extends Controller
{
    public const MIMES = 'pdf,png,jpg,jpeg,webp,gif,xlsx,xls,csv,ods';

    public function start(Request $request, SalesDocument $document): JsonResponse
    {
        $this->authorize('projects.update');
        abort_unless($document->isPacking(), 404);
        if (! PackingAi::configured()) {
            return response()->json(['ok' => false, 'message' => __('Claude API açarı daxil edilməyib: Tənzimləmələr → AI bölməsində əlavə edin.')]);
        }
        $v = validator($request->all(), [
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', 'max:20480', 'extensions:'.self::MIMES],
        ], ['files.required' => __('Ən azı bir fayl seçin.'), 'files.max' => __('Ən çox 10 fayl.'), 'files.*.max' => __('Hər fayl ən çox 20 MB.'),
            'files.*.extensions' => __('PDF, şəkil (PNG, JPG) və ya Excel faylı seçin.')]);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'message' => $v->errors()->first()]);
        }
        if (PackingAiRun::where('sales_document_id', $document->id)->whereIn('status', ['queued', 'running'])->where('created_at', '>', now()->subMinutes(20))->exists()) {
            return response()->json(['ok' => false, 'message' => __('Bu sənəd üçün AI artıq işləyir — bitməsini gözləyin.')]);
        }

        $run = PackingAiRun::create(['sales_document_id' => $document->id, 'user_id' => $request->user()->id, 'status' => 'queued']);
        $dir = storage_path('app/packing-ai/'.tenant()->id.'/'.$run->id);
        $files = [];
        foreach ($request->file('files') as $i => $file) {
            $name = Str::limit(preg_replace('/[^\pL\pN._ -]+/u', '_', $file->getClientOriginalName()), 120, '');
            $path = $file->move($dir, ($i + 1).'-'.Str::random(6).'.'.strtolower($file->getClientOriginalExtension() ?: 'bin'))->getPathname();
            $files[] = ['path' => $path, 'name' => $name, 'mime' => (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path), 'size' => filesize($path)];
        }
        $run->update(['files' => $files]);
        ConvertPackingList::dispatch($run->id, tenant()->id);

        return response()->json(['ok' => true, 'run' => $run->id, 'status' => 'queued', 'url' => route('packing-ai.status', $run)]);
    }

    public function status(PackingAiRun $run): JsonResponse
    {
        $this->authorize('projects.view');
        if (! $run->isFinished() && $run->created_at->lt(now()->subMinutes(20))) {   // the worker died with it
            $run->update(['status' => 'failed', 'error' => __('AI vaxtında cavab vermədi — yenidən cəhd edin.'), 'finished_at' => now()]);
        }

        return response()->json(['ok' => true, 'status' => $run->status, 'message' => $run->error,
            'seconds' => (int) $run->created_at->diffInSeconds(now())]);
    }

    /** The table as it was before the last conversion (none: back to the pallets). */
    public function undo(Request $request, SalesDocument $document): RedirectResponse
    {
        $this->authorize('projects.update');
        abort_unless($document->isPacking(), 404);
        $run = PackingAiRun::where('sales_document_id', $document->id)->where('status', 'done')->latest('id')->first();
        if (! $run) {
            return back()->with('error', __('Geri alınacaq AI dəyişikliyi yoxdur.'));
        }
        $document->forceFill(['packing_table' => $run->previous, 'updated_by' => $request->user()->id])->save();
        $run->update(['status' => 'undone']);

        return back()->with('success', __('AI-ın dəyişikliyi geri alındı.'));
    }

    /** Back to our form as it starts: a row per product of the proforma. */
    public function clear(Request $request, SalesDocument $document, \App\Support\Invoices\SalesDocumentBuilder $builder): RedirectResponse
    {
        $this->authorize('projects.update');
        abort_unless($document->isPacking(), 404);
        $builder->ensurePackingTable($document, fresh: true);
        $document->forceFill(['updated_by' => $request->user()->id])->save();

        return back()->with('success', __('Packing List standart formaya qaytarıldı: proformanın məhsulları ilə.'));
    }
}
