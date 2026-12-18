<?php

namespace App\Http\Controllers;

use App\Jobs\ReadContractFile;
use App\Models\Contract;
use App\Models\Project;
use App\Services\NumberGenerator;
use App\Support\Contracts\ContractImport;
use App\Support\Contracts\ContractReader;
use App\Support\Packing\PackingAi;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** «Müqaviləni fayldan oxu»: the uploaded contract is read by Claude, then the usual contract form opens filled in. */
class ContractImportController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('contracts.create');
        $request->validate([
            'file' => ['required', 'file', 'max:20480', 'extensions:'.implode(',', ContractReader::EXTENSIONS)],
            'project_id' => ['nullable', 'integer'],
        ], ['file.extensions' => __('PDF, Word (.docx) və ya şəkil (PNG, JPG) seçin.'), 'file.max' => __('Fayl ən çox 20 MB ola bilər.')], ['file' => __('Müqavilə faylı')]);
        if (! PackingAi::configured()) {
            return back()->with('error', __('Müqaviləni AI oxuyur — bunun üçün Tənzimləmələr → AI-da Claude API açarı lazımdır.'));
        }
        $file = $request->file('file');
        if (! ContractReader::genuine($file->getRealPath(), strtolower($file->getClientOriginalExtension()))) {
            return back()->withErrors(['file' => __('Fayl zədəlidir və ya adındakı formatda deyil.')]);
        }
        $import = ContractImport::start($file, $request->user()->id, Project::find($request->integer('project_id'))?->id);

        return redirect()->route('contracts.import.review', $import->token);
    }

    public function review(Request $request, string $token, NumberGenerator $numbers): View
    {
        $this->authorize('contracts.create');
        $import = ContractImport::find($token, $request->user()->id) ?? abort(404);
        $d = $import->data;
        if ($d['status'] !== 'ready') {
            $age = now()->diffInSeconds(Carbon::parse($d['created']), true);
            if ($d['status'] === 'reading' && $age > 900) {   // the process died with it
                $import->data = ['status' => 'failed', 'error' => __('AI vaxtında cavab vermədi — yenidən cəhd edin.')] + $d;
                $import->save();
            } elseif ($d['status'] === 'reading' && empty($d['started_at']) && $age > 60 && empty($d['requeued'])) {   // never started: hand it to the queue
                $import->data['requeued'] = true;
                $import->save();
                ReadContractFile::dispatch($token, tenant()->id, $request->user()->id);
            }

            return view('contracts.import-reading', ['import' => $import->data]);
        }

        $a = $d['analysis'];
        $c = $a['contract'];
        $contract = new Contract($c);
        $contract->number = $c['number'] ?: $numbers->next('contract');
        $contract->currency = $c['currency'] ?? 'USD';
        $contract->status = $a['signed'] === 'both' ? 'signed' : 'draft';
        $contract->responsible_id = $request->user()->id;
        $contract->service_terms = $a['service'] ?: null;
        if ($project = Project::find($d['project_id'])) {
            $contract->project_id = $project->id;
            $contract->setRelation('project', $project);
        }
        $match = $import->match();
        if ($match) {
            $contract->counterparty_id = $match->id;
            $contract->setRelation('counterparty', $match);
            $contract->kind = $match->isLogistics() ? 'service' : $contract->kind;
            $parent = $a['amendment_to'] !== '' ? Contract::where('number', $a['amendment_to'])->where('counterparty_id', $match->id)->first() : null;
            $contract->parent_id = $parent?->id;
        }

        return view('contracts.form', ['contract' => $contract, 'payments' => $a['payments'], 'import' => [
            'token' => $token, 'name' => $d['name'], 'party' => $a['party'], 'match' => $match, 'missing' => $match ? $import->missing($match) : [],
            'our_side' => $a['our_side'], 'our_party' => $a['our_party'], 'signed' => $a['signed'], 'check' => $a['check'],
            'no_amount' => $c['amount'] <= 0, 'no_date' => ! $c['contract_date'], 'no_currency' => ! $c['currency'],
            'existing' => $c['number'] !== '' ? Contract::where('number', $c['number'])->first() : null,
        ]]);
    }
}
