<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Mail\SystemMail;
use App\Models\BankFeeRule;
use App\Models\Category;
use App\Models\User;
use App\Services\MailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(Request $request): View
    {
        $u = $request->user();
        $sections = array_values(array_filter([
            $u->can('settings.view') ? ['company', 'building', __('Şirkət'), __('Ad, VÖEN, rekvizitlər, loqo')] : null,
            $u->can('users.view') ? ['users.index', 'users', __('İstifadəçilər'), __('Dəvət, rollar, aktivlik, məcburi çıxış')] : null,
            $u->can('users.view') ? ['roles.index', 'shield', __('Rollar və icazələr'), __('Modul üzrə baxış, yaratma, redaktə, silmə, export, import')] : null,
            $u->can('settings.view') ? ['general', 'settings', __('Ümumi ayarlar'), __('Header valyutaları, xatırlatma qaydaları, nömrələmə')] : null,
            $u->can('settings.view') ? ['mail', 'mail', 'Mail (SMTP)', __('Şirkətin mail serveri və test məktubu')] : null,
            $u->can('settings.view') ? ['categories', 'layers', __('Kateqoriyalar'), __('Bank əməliyyatlarının kateqoriyaları')] : null,
            $u->can('logs.view') ? ['logs.logins', 'log-out', __('Giriş-çıxış logları'), __('Kim, nə vaxt, haradan daxil olub')] : null,
            $u->can('logs.view') ? ['logs.sessions', 'monitor', __('Aktiv sessiyalar'), __('Açıq sessiyalar və uzaqdan bağlama')] : null,
            $u->can('logs.view') ? ['logs.audit', 'history', __('Audit jurnalı'), __('Hər yaratma, dəyişmə və silmə')] : null,
            $u->can('logs.view') ? ['logs.mail', 'send', __('Mail jurnalı'), __('Göndərilmiş məktublar və xətalar')] : null,
        ]));
        abort_if(! $sections, 403);

        return view('settings.index', ['sections' => $sections, 'company' => tenant()->load('plan'), 'usersCount' => User::forTenant()->count()]);
    }

    public function company(): View
    {
        return view('settings.company', ['company' => tenant()]);
    }

    public function updateCompany(Request $request): RedirectResponse
    {
        $company = tenant();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'voen' => ['nullable', 'digits:10'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'director_name' => ['nullable', 'string', 'max:120'],
            'bank_details' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'stamp' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:1024'],
            'signature' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:1024'],
        ], [], ['bank_details' => __('Bank rekvizitləri'), 'logo' => __('Loqo'), 'stamp' => __('Möhür'), 'signature' => __('İmza')]);

        foreach ($company->setting('documents.design') ? ['stamp', 'signature'] : [] as $mark) {   // put on the PDFs of the company's own design
            if ($request->hasFile($mark) || $request->boolean('remove_'.$mark)) {
                if ($old = $company->setting('documents.'.$mark)) {
                    Storage::disk('local')->delete($old);
                }
                $company->putSetting('documents.'.$mark, $request->hasFile($mark) ? $request->file($mark)->store('marks/'.$company->id, 'local') : null);
            }
        }

        if ($request->hasFile('logo')) {
            if ($company->logo_path) {
                Storage::disk('local')->delete($company->logo_path);
            }
            $data['logo_path'] = $request->file('logo')->store('logos/'.$company->id, 'local');
        }
        unset($data['logo'], $data['stamp'], $data['signature']);
        $company->update($data);
        if ($company->wasChanged('director_name')) {
            \App\Support\Invoices\Signatories::syncCompany($company);
        }

        return back()->with('success', __('Şirkət məlumatları yeniləndi.'));
    }

    /** Təsdiq axını: who approves a calculated invoice, in which order. */
    public function approvals(): View
    {
        return view('settings.approvals', [
            'company' => tenant(),
            'users' => \App\Models\User::forTenant()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'position', 'email']),
            'steps' => array_values((array) tenant()->setting('approval_flow', [])),
        ]);
    }

    public function updateApprovals(Request $request): RedirectResponse
    {
        $steps = array_values(array_filter((array) $request->input('steps', []), fn ($s) => ! empty($s['user_id'])));
        $request->merge(['steps' => $steps]);
        $data = $request->validate([
            'steps' => ['array', 'max:10'],
            'steps.*.user_id' => ['required', 'integer', 'distinct', \App\Rules\TenantExists::plain('users')],
            'steps.*.title' => ['nullable', 'string', 'max:80'],
        ], ['steps.*.user_id.distinct' => __('Eyni şəxs axında iki dəfə ola bilməz.')], ['steps.*.user_id' => __('Təsdiqləyən şəxs')]);

        $company = tenant();
        $company->putSetting('approval_flow', array_map(fn ($s) => ['user_id' => (int) $s['user_id'], 'title' => trim((string) ($s['title'] ?? ''))], $data['steps'] ?? []));
        $company->save();

        return back()->with('success', count($data['steps'] ?? []) ? __('Təsdiq axını yadda saxlanıldı (').count($data['steps']).__(' addım).') : __('Təsdiq axını təmizləndi.'));
    }

    public function general(): View
    {
        return view('settings.general', ['company' => tenant()]);
    }

    public function updateGeneral(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ticker_currencies' => ['required', 'array', 'min:1', 'max:12'],
            'ticker_currencies.*' => [Rule::in(array_diff(config('glaust.currencies'), ['AZN']))],
            'contract_reminder_days' => ['nullable', 'string', 'max:40', 'regex:/^\s*\d{1,3}(\s*,\s*\d{1,3})*\s*$/'],
            'payment_reminder_days' => ['nullable', 'string', 'max:40', 'regex:/^\s*\d{1,3}(\s*,\s*\d{1,3})*\s*$/'],
            'task_reminder_days' => ['nullable', 'string', 'max:40', 'regex:/^\s*\d{1,3}(\s*,\s*\d{1,3})*\s*$/'],
            'digest_time' => ['required', 'date_format:H:i'],
            'numbering.project' => ['required', 'string', 'max:40'],
            'numbering.contract' => ['required', 'string', 'max:40'],
            'numbering.shipment' => ['required', 'string', 'max:40'],
        ], ['*.regex' => __('Günləri vergüllə yazın, məs: 30, 7, 1')], [
            'ticker_currencies' => __('Header valyutaları'), 'contract_reminder_days' => __('Müqavilə xatırlatmaları'),
            'payment_reminder_days' => __('Ödəniş xatırlatmaları'), 'task_reminder_days' => __('Tapşırıq xatırlatmaları'), 'digest_time' => __('Xülasə vaxtı'),
        ]);

        $days = fn (?string $s) => collect(explode(',', (string) $s))->map(fn ($d) => trim($d))->filter(fn ($d) => $d !== '')
            ->map(fn ($d) => min(365, (int) $d))->unique()->sortDesc()->values()->all();
        $company = tenant();
        $company->putSetting('ticker_currencies', array_values($data['ticker_currencies']));
        $company->putSetting('contract_reminder_days', $days($data['contract_reminder_days'] ?? ''));
        $company->putSetting('payment_reminder_days', $days($data['payment_reminder_days'] ?? ''));
        $company->putSetting('task_reminder_days', $days($data['task_reminder_days'] ?? ''));
        $company->putSetting('digest_time', $data['digest_time']);
        $company->putSetting('numbering', $data['numbering']);
        $company->save();

        return back()->with('success', __('Ayarlar yadda saxlanıldı.'));
    }

    public function mail(): View
    {
        return view('settings.mail', ['company' => tenant()]);
    }

    public function updateMail(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'smtp_host' => ['nullable', 'string', 'max:190'],
            'smtp_port' => ['nullable', 'integer', 'between:1,65535'],
            'smtp_username' => ['nullable', 'string', 'max:190'],
            'smtp_password' => ['nullable', 'string', 'max:190'],
            'smtp_encryption' => ['nullable', Rule::in(['tls', 'ssl'])],
            'smtp_from_address' => ['nullable', 'required_with:smtp_host', 'email', 'max:190'],
            'smtp_from_name' => ['nullable', 'string', 'max:190'],
        ], [], ['smtp_host' => 'SMTP server', 'smtp_from_address' => __('Göndərən email')]);

        // An empty password field keeps the stored one.
        if (blank($data['smtp_password'] ?? null)) {
            unset($data['smtp_password']);
        }
        tenant()->update($data);

        return back()->with('success', __('Mail ayarları yadda saxlanıldı. «Test mail göndər» ilə yoxlayın.'));
    }

    /** Claude for the packing lists: the company's API key, stored encrypted, never shown again. */
    public function ai(): View
    {
        $company = tenant();

        $from = \App\Support\Packing\PackingAi::source($company)[1] ?? null;

        return view('settings.ai', ['company' => $company, 'hasKey' => (bool) $company->setting('ai.anthropic_key'),
            'badKey' => $company->setting('ai.anthropic_key') && ! \App\Support\Packing\PackingAi::readable($company),
            'groupKey' => $from && $from->id !== $company->id ? $from->name : null,
            'serverKey' => (bool) config('services.anthropic.key'), 'model' => \App\Support\Packing\PackingAi::MODEL]);
    }

    public function updateAi(Request $request): RedirectResponse
    {
        $data = $request->validate(['anthropic_key' => ['nullable', 'string', 'max:300', 'regex:/^sk-ant-[A-Za-z0-9_\-]+$/'], 'remove' => ['boolean']],
            ['anthropic_key.regex' => __('Claude API açarı «sk-ant-» ilə başlayır.')], ['anthropic_key' => __('API açarı')]);
        $company = tenant();
        if ($request->boolean('remove')) {
            $company->putSetting('ai.anthropic_key', null);
            $company->save();

            return back()->with('success', __('API açarı silindi.'));
        }
        // An empty field keeps the stored key.
        if (! blank($data['anthropic_key'] ?? null)) {
            $company->putSetting('ai.anthropic_key', \Illuminate\Support\Facades\Crypt::encryptString(trim($data['anthropic_key'])));
            $company->save();
        }

        return back()->with('success', __('AI ayarları yadda saxlanıldı.'));
    }

    public function testMail(Request $request, MailService $mail): RedirectResponse
    {
        $company = tenant();
        if (! $company->hasOwnSmtp()) {
            return back()->with('error', __('Əvvəlcə SMTP server və göndərən emaili yadda saxlayın.'));
        }
        $to = $request->validate(['to' => ['required', 'email']], [], ['to' => __('Alıcı')])['to'];

        $error = $mail->test($company, $to, new SystemMail(
            mailSubject: __('Test məktubu — TradeFlow'),
            heading: __('SMTP ayarları işləyir'),
            lines: [__('Bu məktub ').$company->name.__(' şirkətinin mail ayarlarını yoxlamaq üçün göndərilib.'), 'Server: '.$company->smtp_host.':'.$company->smtp_port.' · '.now()->format('d.m.Y H:i')],
            companyName: $company->name,
        ));

        return $error
            ? back()->with('error', __('Göndərilmədi: ').$error)
            : back()->with('success', __('Server məktubu qəbul etdi. :v1 qutusunu (və spam qovluğunu) yoxlayın — qəbul olunması çatdırılma demək deyil.', ['v1' => $to]));
    }

    public function categories(): View
    {
        return view('settings.categories', ['categories' => Category::withCount('transactions')->where('scope', 'bank')->orderBy('name')->get(),
            'incomes' => Category::withCount('transactions')->where('scope', 'income')->orderBy('name')->get()]);
    }

    /** «Pul axınında göstərilsin» on / off for a bank or income category (an expense category is set on its own page). */
    public function toggleCashflow(Category $category): RedirectResponse
    {
        abort_unless(in_array($category->scope, ['bank', 'income'], true), 404);
        $category->update(['cashflow' => ! $category->inCashflow()]);

        return back()->with('success', $category->cashflow ? __('«:v1» pul axınında göstərilir.', ['v1' => $category->name]) : __('«:v1» pul axınında göstərilmir.', ['v1' => $category->name]));
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('categories')->where('company_id', tenant()->id)->where('scope', 'bank')],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ], ['name.unique' => __('Bu adda kateqoriya var.')], ['name' => 'Ad']);
        Category::create($data + ['scope' => 'bank']);

        return back()->with('success', __('Kateqoriya əlavə edildi.'));
    }

    public function destroyCategory(Category $category): RedirectResponse
    {
        $category->delete();

        return back()->with('success', __('Kateqoriya silindi (əməliyyatlar kateqoriyasız qaldı).'));
    }

    /**
     * Bank komissiyası: the company's fee rules — per bank (or every bank) and currency, each from its date on; the
     * system rule holds before them. Each company keeps its own.
     */
    public function bankFees(): View
    {
        $rules = BankFeeRule::orderBy('valid_from')->orderBy('id')->get();
        $today = today()->toDateString();
        // which rule each payment made today would take, per bank of the company and currency
        $banks = \App\Models\BankAccount::query()->whereNotNull('bank_name')->distinct()->orderBy('bank_name')->pluck('bank_name')
            ->merge($rules->pluck('bank_name')->filter())->unique(fn ($b) => BankFeeRule::bankKey($b))->values();

        return view('settings.bank-fees', [
            'rules' => $rules->sortBy([['bank_name', 'asc'], ['currency', 'asc'], ['valid_from', 'desc']])->values(),
            'system' => config('glaust.bank_fees', []),
            'banks' => $banks,
            'currencies' => config('glaust.currencies', []),
            'today' => $today,
            'inForce' => fn ($r) => BankFeeRule::inForce($r->currency, $today, $r->bank_name),
        ]);
    }

    public function storeBankFee(Request $request): RedirectResponse
    {
        // 0,25 or 1 000 as typed
        $request->merge(collect(['percent', 'minimum', 'maximum'])->filter(fn ($k) => $request->filled($k))
            ->mapWithKeys(fn ($k) => [$k => str_replace([' ', "\u{00A0}", ','], ['', '', '.'], (string) $request->input($k))])->all());
        $data = $request->validate([
            'bank_name' => ['nullable', 'string', 'max:255'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'valid_from' => ['required', 'date'],
            'percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'minimum' => ['nullable', 'numeric', 'min:0'],
            'maximum' => ['nullable', 'numeric', 'gte:minimum'],
        ], ['maximum.gte' => __('Ən çox məbləğ ən az məbləğdən kiçik ola bilməz.')],
            ['bank_name' => 'Bank', 'currency' => 'Valyuta', 'valid_from' => 'Tarix', 'percent' => 'Faiz', 'minimum' => 'Ən az', 'maximum' => 'Ən çox']);
        $data['currency'] = strtoupper($data['currency']);
        $data['bank_name'] = BankFeeRule::bankKey($data['bank_name'] ?? null) === null ? null : trim($data['bank_name']);
        $data['valid_from'] = \Illuminate\Support\Carbon::parse($data['valid_from'])->toDateString();
        $data['minimum'] = (float) ($data['minimum'] ?? 0);
        $data['maximum'] = isset($data['maximum']) && $data['maximum'] !== '' ? (float) $data['maximum'] : null;

        // one rule per bank, currency and date: the same again replaces it
        $rule = BankFeeRule::where('currency', $data['currency'])->whereDate('valid_from', $data['valid_from'])->get()
            ->first(fn ($r) => BankFeeRule::bankKey($r->bank_name) === BankFeeRule::bankKey($data['bank_name'])) ?? new BankFeeRule;
        $rule->fill($data + ['created_by' => $request->user()->id])->save();

        return back()->with('success', __(':bank · :cur: yeni qayda :date tarixindən qüvvədədir.', ['bank' => $data['bank_name'] ?? __('Bütün banklar'),
            'cur' => $data['currency'], 'date' => \Illuminate\Support\Carbon::parse($data['valid_from'])->format('d.m.Y')]));
    }

    public function destroyBankFee(BankFeeRule $bankFeeRule): RedirectResponse
    {
        $bankFeeRule->delete();

        return back()->with('success', __('Qayda silindi — həmin tarixdən əvvəlki qayda qüvvədədir.'));
    }
}
