<?php

namespace App\Support\Contracts;

use App\Jobs\ReadContractFile;
use App\Models\Contract;
use App\Models\Counterparty;
use App\Rules\Iban;
use App\Support\Invoices\Signatories;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A contract file waiting to become a contract: the file and a JSON with its state (reading → ready | failed) in the
 * company's private import folder, seen only by the user who uploaded it. Saved with the form: the other side goes into
 * the CRM (or its empty fields are filled) and the file stays with the contract.
 */
class ContractImport
{
    public const MIME = ['pdf' => 'application/pdf', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'];

    private function __construct(public string $token, public array $data) {}

    public static function start(UploadedFile $file, int $userId, ?int $projectId): self
    {
        $token = (string) Str::uuid();
        $ext = strtolower($file->getClientOriginalExtension());
        $import = new self($token, [
            'type' => 'contract', 'user_id' => $userId, 'project_id' => $projectId, 'name' => mb_substr($file->getClientOriginalName(), 0, 190),
            'ext' => $ext, 'mime' => self::MIME[$ext], 'size' => $file->getSize(), 'status' => 'reading', 'created' => now()->toIso8601String(), 'analysis' => null,
        ]);
        $file->storeAs(self::dir(), $token.'.'.$ext, 'local');
        $import->save();
        ReadContractFile::dispatchAfterResponse($token, tenant()->id, $userId);

        return $import;
    }

    public static function find(mixed $token, int $userId): ?self
    {
        if (! is_string($token) || ! Str::isUuid($token)) {
            return null;
        }
        $data = json_decode((string) Storage::disk('local')->get(self::dir().'/'.$token.'.json'), true);

        return is_array($data) && ($data['type'] ?? '') === 'contract' && (int) $data['user_id'] === $userId ? new self($token, $data) : null;
    }

    public function save(): void
    {
        Storage::disk('local')->put(self::dir().'/'.$this->token.'.json', json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public function path(): string
    {
        return self::dir().'/'.$this->token.'.'.$this->data['ext'];
    }

    /** The other side in the CRM: by its tax number, else its account, else as Claude recognised it in the list, else by the exact name. */
    public function match(): ?Counterparty
    {
        return self::matchParty($this->data['analysis']);
    }

    public static function matchParty(array $a): ?Counterparty
    {
        $p = $a['party'];

        return ($p['voen'] !== '' ? Counterparty::where('voen', $p['voen'])->first() : null)
            ?? ($p['iban'] !== '' ? Counterparty::where('iban', $p['iban'])->first() : null)
            ?? ($a['crm_id'] ? Counterparty::find($a['crm_id']) : null)
            ?? ($p['name'] !== '' ? Counterparty::where('name', $p['name'])->first() : null);
    }

    /** What the contract knows and the CRM does not yet: the empty fields only. */
    public function missing(Counterparty $cp): array
    {
        return self::blanks($cp, $this->data['analysis']['party']);
    }

    private static function blanks(Counterparty $cp, array $party): array
    {
        $new = array_filter($party, fn ($v, $f) => $v !== '' && ! in_array($f, ['name', 'country'], true) && blank($cp->{$f}), ARRAY_FILTER_USE_BOTH);
        // a card made from the name alone has the default country, not one somebody checked
        if ($party['country'] !== '' && $party['country'] !== $cp->country && blank($cp->address) && blank($cp->voen) && blank($cp->city)) {
            $new['country'] = $party['country'];
        }
        // a bank is taken whole or not at all: never one bank's name beside another's account
        if (filled($cp->iban) || filled($cp->swift) || filled($cp->bank_name)) {
            unset($new['iban'], $new['swift'], $new['bank_name']);
        }
        if (isset($new['voen']) && Counterparty::withTrashed()->where('voen', $new['voen'])->exists()) {
            unset($new['voen']);
        }

        return $new;
    }

    public function fill(Counterparty $cp): void
    {
        self::fillParty($cp, $this->data['analysis']['party']);
    }

    /** @return list<string> the fields filled */
    public static function fillParty(Counterparty $cp, array $party): array
    {
        if ($new = self::blanks($cp, $party)) {
            $cp->update($new);
            if (isset($new['director_name'])) {
                Signatories::syncCounterparty($cp);
            }
        }

        return array_keys($new);
    }

    /** The new CRM record from the form's «party» fields (checked by the person), of the type the contract's kind needs. */
    public static function createParty(Request $request): Counterparty
    {
        $party = (array) $request->input('party');
        $party['iban'] = Iban::normalize((string) ($party['iban'] ?? ''));
        $party['voen'] = preg_replace('/[^\p{L}\p{N}\-\/]/u', '', (string) ($party['voen'] ?? '')) ?: null;
        $party['swift'] = strtoupper(trim((string) ($party['swift'] ?? ''))) ?: null;
        $request->merge(['party' => $party]);
        if (! $request->user()->can('crm.create')) {
            throw ValidationException::withMessages(['party.name' => __('Kontragent yaratmağa icazəniz yoxdur.')]);
        }
        $rules = ['name' => ['required'], 'country' => ['required'], 'email' => ['nullable', 'email'], 'iban' => ['nullable', new Iban],
            'voen' => ['nullable', Rule::unique('counterparties', 'voen')->where('company_id', tenant()->id)],
            'swift' => ['nullable', 'regex:/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/']];
        $all = [];
        foreach (ContractReader::PARTY as $f => $max) {
            $all["party.$f"] = array_merge($rules[$f] ?? ['nullable'], ['string', 'max:'.$max]);
        }
        $data = Validator::make($request->all(), $all, [
            'party.voen.unique' => __('Bu VÖEN ilə kontragent artıq mövcuddur (silinmişlər daxil).'),
            'party.swift.regex' => __('SWIFT/BIC kodu 8 və ya 11 simvol olmalıdır.'),
        ], ['party.name' => __('Ad'), 'party.country' => __('Ölkə'), 'party.email' => 'Email', 'party.voen' => __('VÖEN')])->validate()['party'];

        return Counterparty::create(array_map(fn ($v) => filled($v) ? trim($v) : null, $data) + ['entity_type' => 'legal',
            'type' => ['sale' => 'customer', 'service' => 'logistics'][$request->input('kind')] ?? 'supplier']);
    }

    /** The file becomes the contract's attachment; the pending import is over. */
    public function attachTo(Contract $contract): void
    {
        $disk = Storage::disk('local');
        $path = 'attachments/'.tenant()->id.'/'.now()->format('Y/m').'/'.Str::uuid().'.'.$this->data['ext'];
        if ($disk->exists($this->path())) {
            $disk->move($this->path(), $path);
            $contract->attachments()->create(['original_name' => $this->data['name'], 'path' => $path, 'mime' => $this->data['mime'],
                'size' => $this->data['size'], 'uploaded_by' => $this->data['user_id']]);
        }
        $disk->delete(self::dir().'/'.$this->token.'.json');
    }

    private static function dir(): string
    {
        return 'imports/'.tenant()->id;
    }
}
