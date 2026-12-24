# TradeFlow (Glaust MS) — system guide for the in-app assistant

This guide describes what the system does and where each thing is. UI labels are quoted exactly as they appear in the Azerbaijani interface, in «guillemets». When answering, name the path as: menu section → menu item → page → tab → section → button. If a feature is not described here, do not invent it; say you are not sure, or that it is not available (see «Not available» at the end).

**Naming:** this guide says *Trade* for one buy-and-resell lot; the interface calls it «Sifariş» (plural «Sifarişlər»; codes like FAP/01 — the first letters of the seller, our company and the buyer, numbered per that trio). When answering in Azerbaijani, say «sifariş», never «Trade».

## 1. Basics

### 1.1 What the system is
- A multi-company (multi-tenant) business system for trading companies. The core flow is the **Trade**: we buy goods from a seller («Satıcı»), add logistics and our commission, convert the price into the buyer's currency, and sell to a buyer («Alıcı»). We are the intermediary («Vasitəçi»).
- Supporting modules: project board, projects and tasks, CRM, contracts, reconciliation acts, bank, expenses, currency rates, purchasing, warehouse, analytics and reports, imports, settings.
- The interface languages are Azerbaijani, Russian and English («Azərbaycan», «Русский», «English»). Azerbaijani is the main language, and the labels in this guide are the Azerbaijani ones.

### 1.2 Exchange rates: CBAR only
- Every currency figure is converted at the official rate of the Central Bank of Azerbaijan (CBAR) for the relevant date.
- **No substitute rate is ever used.** If CBAR has no rate for that date and currency, the operation is not saved. The error reads like «Mərkəzi Bankın dd.mm.yyyy tarixli XXX məzənnəsi tapılmadı.»
- **Future dates are refused**, with the message «Gələcək tarix üçün məzənnə dərc olunmur.» This is because CBAR answers a future date with its latest bulletin.
- On weekends and holidays, the bulletin in force applies (for example Friday's), and the bulletin date is shown.
- If CBAR cannot be reached, the message is «CBAR əlçatan deyil». A user with the «CBAR kursları importu» permission can then load the bulletin by hand (see 9.4).
- A bank may apply its own rate. Bank operations store both the CBAR rate and the bank's actual rate, and the difference is the «Kurs fərqi».
- AZN is the base currency, with a rate of 1. Rates are AZN per 1 unit; RUB and JPY are published for 100 units, and the nominal is divided out.
- Currencies offered in forms: AZN, USD, EUR, RUB, TRY, GBP, GEL, CNY, AED, KZT, UAH, CHF, JPY.

### 1.3 Companies and the company switcher
- Each company's data is fully separate: its own dashboard, bank accounts, projects and reports.
- **Switching company:**
  1. Click the company block at the top of the sidebar («Seçilmiş şirkət», button title «Şirkəti seç»), or the header dropdown «Şirkətlərim», which appears when you have more than one company.
  2. Pick the company from the list.
  - You land on the dashboard of that company. The chosen analytics period is reset.
- **Creating a company** (company admins or the platform owner only):
  1. Click «Yeni şirkət».
  2. Fill «Şirkətin adı» (required) and «VÖEN» (optional).
  3. Click «Yarat».
  - The new company gets the same plan and subscription as the current one, and you become its admin.
  - Users of the company group are shared with it.
  - Its data starts empty: bank accounts and projects must be added there.
- A user can have a different role in each company.

### 1.4 Permissions
- **Rule format.** A permission is `module.action`.
  - Modules: «İdarə paneli», «Layihələr», «CRM», «Müqavilələr», «Bank əməliyyatları», «Logistika», «Xərclər», «Anbar», «Satınalma», «Hesabatlar», «Valyuta məzənnələri», «Tənzimləmələr», «İstifadəçilər», «Loglar və audit».
  - Actions: «Baxış» (view), «Yaratma» (create), «Redaktə» (update), «Silmə» (delete), «Export», «Import». Not every module has every action.
- **System roles:**
  - «Admin»: everything.
  - «Menecer»: projects, CRM, contracts, reports fully; logistics view/create/update; bank view; expenses view/create/update; currency view.
  - «Mühasib»: bank, expenses, reports fully; contracts view/export; CRM view/create/update/export; projects view; currency view.
  - «Logist»: logistics fully; CRM view/create; contracts, projects, currency view; reports view.
  - «İşçi»: dashboard, projects, CRM, currency view only.
  - Only Admin has settings, users and logs by default.
- **Custom roles.** An admin can create more roles, and can give a single user exceptions. See 13.4 and 13.5.
- **Plan modules.** The company's plan (tariff) switches on or off: projects, CRM, contracts, bank, logistics, reports. A module that is not in the plan is closed even for Admin. The dashboard, currency, settings, users, logs, expenses, warehouse and purchasing are always available.
- **What a user sees.** Menu items and buttons are hidden when the user lacks the permission. A direct link answers "403". If a user cannot see a menu item or button described here, they need the permission, or the module is not in the plan. Tell them to ask the company admin.
- **Who decides on Trades.** Most Trade, invoice and project work is under «Layihələr»: view, create, update and delete. Money movements on a Trade need «Bank əməliyyatları» permissions: create (pay), update, delete.

### 1.5 Subscription
- If the company's trial or subscription has ended or is suspended, every page shows «Abunə müddəti bitib və ya dayandırılıb…».
- The data is kept. The button «Dəstəyə yaz» contacts support.
- Companies and first users are created by the platform owner. There is no self sign-up.

## 2. Screen layout, navigation and personal tools

### 2.1 Sidebar (menu)
Sections and items, each shown only with its permission:
- **No section label:** «İdarə paneli», «Birja», «Mənim işlərim».
- **«İş»:** «Öhdəliklərim», «Layihə idarəetməsi», «Layihələr», «CRM», «Üzləşmə aktları», «Müqavilələr».
- **«Maliyyə və təchizat»:** «Xərclər», «Təsisçi qoyuluşu», «Bank hesabları», «Valyuta alış-satışı», «Bank əməliyyatları», «Bank hesabları auditi», «Valyuta məzənnələri», «CBAR kursları importu», «Məzənnə fərqi».
- **«Satınalma»:** «Satınalma sifarişləri», «Alış qəbulları», «Maliyyət dağıtımı».
- **«Anbar»:** «Anbar qalıqları», «Anbar sənədləri», «Məhsullar», «Anbarlar».
- **«Analitika»:**
  - «Hesabatlar», with the sub-items «Təsisçi hesabatı», «Cashflow», «Alış hesabatları», «Layihə hesabatları», «Kurs fərqləri», «Mənfəət və zərər», «Balans», «Xərclər hesabatı», «Yekun hesabat», «Mənfəətin hesablanması», «Digər hesabatlar».
  - «Importlar».
- **«Sistem»:** «Tənzimləmələr».

Notes:
- «Daralt» collapses the sidebar.
- The tasks list (/tasks) and logistics shipments (/shipments) have no menu item of their own (see 5.3 and 8.4).

### 2.2 Header
- **CBAR rate ticker.** It shows today's CBAR rates for the company's chosen currencies and links to «Valyuta məzənnələri». The currencies are changed in Settings → «Ümumi» → «Header məzənnə lenti».
- **Search** «Axtar və ya əmr…» opens the command palette (2.3).
- **«Yüklə».** Installs the web app (PWA) on the device.
- **«Bugün» button and the bell («Xatırlatmalar»).** One popover with two tabs:
  - «İşlərim»: my tasks that are overdue («Gecikmiş»), due today («Bu gün») or due in the next 3 days. The circle completes a task.
  - «Xatırlatmalar»: active reminders. Each has «1 saat» (snooze one hour), «Sabah» (snooze to tomorrow 09:00) and «Oxundu» (mark read).
  - «Hamısına bax» opens «Mənim işlərim».
  - The popover refreshes every minute.
- **Avatar menu** («Profil menyusu»):
  - «Profil və təhlükəsizlik».
  - «Qısa yollar»: the keyboard shortcuts help.
  - «Tema»: «Açıq», «Qaranlıq» or «Sistem».
  - «Dil»: AZ, RU or EN. The language is saved on the user.
  - «Çıxış»: log out.
  - Super admins also see «Platforma idarəetməsi».

### 2.3 Command palette (Ctrl K)
- **Opening it:** Ctrl+K (Cmd+K on Mac), the `/` key, or the header search button.
- **What it finds:**
  - Every menu page you are allowed to open.
  - Quick "create" commands, group «Yarat».
  - «Excel import».
  - «Profil və təhlükəsizlik».
- **Server search** starts after 2 characters:
  - projects by name or code;
  - tasks;
  - customers and suppliers by name, VÖEN or email;
  - contracts by number or subject;
  - shipments by number, container or CMR.
- **Keys:** ↑ and ↓ to move, Enter to open, Esc to close.

### 2.4 Keyboard shortcuts
- Press `?` to show «Klaviatura qısa yolları».
- Type the letters one after another (for example N then P). Shortcuts do not work while typing in a field. Each shortcut works only with its permission.

| Keys | Opens |
|---|---|
| `g d` | «İdarə paneli» |
| `g m` | «Mənim işlərim» |
| `g p` | «Layihələr» |
| `g o` | «Öhdəliklərim» |
| `g c` | «CRM» |
| `g q` | «Müqavilələr» |
| `g b` | «Bank əməliyyatları» |
| `g a` | «Bank hesabları» |
| `g x` | «Xərclər» |
| `g h` | «Digər hesabatlar» (/reports) |
| `g v` | «Valyuta məzənnələri» |
| `n e` | «Yeni xərc» |
| `n p` | «Yeni layihə» |
| `n t` | «Yeni tapşırıq» |
| `n m` | «Yeni müştəri» |
| `n s` | «Yeni təchizatçı» |
| `n q` | «Yeni müqavilə» |
| `n b` | «Bank əməliyyatı» (new bank transaction) |
| `n x` | «Xatırlatma» (opens «Mənim işlərim») |

### 2.5 Dashboard («İdarə paneli», /, needs dashboard view)
- The page opens with a greeting and a summary of today's tasks and reminders.
- **Widgets:**
  - «Əsas göstəricilər»: KPI tiles.
  - «Qısa yollar».
  - «Gəlir və xərc»: 12 months.
  - «Layihələrin statusu».
  - «Bugünkü işlərim».
  - «Büdcə və faktiki xərc».
  - «Bank hesabları».
  - «Logistika».
  - «TOP-5 kontragent».
  - «Məzənnə dinamikası»: USD, EUR and RUB over 30 days.
  - «Son fəaliyyətlər».
  - Each widget also depends on permissions.
- **Customise the widgets:**
  1. Click «Paneli düzənlə».
  2. Tick or untick widgets, and move them with «Yuxarı» and «Aşağı».
  3. Click «Yadda saxla».
  - The layout is personal.

### 2.6 «Mənim işlərim» (/my-work, every user)
- **My open tasks** are grouped «Gecikmiş», «Bu gün», «Bu həftə» and «Sonra və tarixsiz». The circle marks a task done.
- **Button «Tapşırıq»** creates a new task (needs projects create).
- **Personal reminder**, in the card «Yeni xatırlatma»:
  1. Fill «Nə xatırladılsın?».
  2. Set «Nə vaxt?» (must be in the future).
  3. Optionally fill «Qeyd».
  4. Click «Əlavə et».
  - When the time comes, the reminder appears in the header and is emailed.
- **The «Xatırlatmalar» list** shows my unread reminders with their source:
  - «Şəxsi», «Müqavilənin bitməsi», «Ödəniş tarixi», «Tapşırığın son tarixi», «Gecikən yük», «Təsdiq», «Logistika ödənişi»;
  - «Layihə idarəetməsi: sizə ötürüldü / şərh / son müddət / gecikmə».
  - ✓ («Oxundu») closes a reminder. Only personal reminders can be deleted (trash icon).

### 2.6a «Poçt qutusu» (mailbox, /mail, every user)
- Each user connects their **own** e-mail; the letters are visible only to them.
- **Connecting:** menu «Poçt qutusu» → «Poçtu qoş» (or «Poçt ayarları»):
  1. Enter «E-poçt ünvanı» and «Parol». For Gmail, Yandex, Mail.ru, Outlook and any mail with two-step verification an **app password** («tətbiq parolu») is needed, not the normal password (Gmail: Google account → Security → 2-Step Verification → App passwords).
  2. «Ətraflı ayarlar» (optional): «IMAP server», «Port» (993), «Şifrələmə» (SSL/TLS or STARTTLS), «İstifadəçi adı». Left empty, the server is guessed from the address (well-known providers, else mail.domain / imap.domain).
  3. Click «Yoxla və qoş». The system tests the connection; on success the latest 15 letters are brought in (without pop-ups).
- **How it works:** the mailbox is checked every 2 minutes, read-only (letters stay unread in the mail itself). Every new letter is read by the AI: what it is about, who wrote (matched with the CRM by address or company domain), which Trade it belongs to (by invoice/contract/Trade numbers, the company, the goods), where that Trade stands on the board, and what to do next. Needs the company's Claude API key (Settings → «AI»); without it letters still come in, without the AI report.
- **Pop-up:** while the user is in the system, a card slides in at the top-right: «Yeni məktub», sender, subject, the AI summary, the Trade with its step and assignee, «Nə etməli», and buttons «Məktubu aç», «Layihəyə keç», ✕ (close). Adverts and newsletters do not pop up.
- **The page «Poçt qutusu»:** filters «Hamısı», «Oxunmamış», «Layihəyə aid», «Təcili», «Reklam / bülleten»; search; «Yenilə» checks the mail now; «Poçt ayarları».
- **A letter's page:** the text, attachments (download), the «AI hesabatı» card, the «Layihə» card with the Trade's step. «Dəyiş» sets the Trade by hand if the AI got it wrong; «Yenidən analiz et» runs the AI again.
- **Disconnect:** «Poçt ayarları» → «Poçtu ayır»: the letters brought here are removed from the system; nothing is deleted in the mail itself.
- **Sending buyer documents:** the connected mailbox is also used to send a buyer document by e-mail («E-poçtla göndər», see 3.3). Sending uses the same login over SMTP; the SMTP server is found from the IMAP one (Gmail smtp.gmail.com:465, Outlook smtp.office365.com:587, imap.x → smtp.x, else the same host, port 465). It can be set under «Ətraflı ayarlar»: «SMTP server», «SMTP port», «SMTP şifrələmə». Other letters (replies, new letters) are not sent from the system.

### 2.7 Notifications by email
- Reminders are also emailed if the user keeps «Xatırlatmalar maillə» on in the profile.
- A daily morning summary is sent if «Gündəlik xülasə» is on. Its time is set in Settings → «Ümumi».
- Mail goes through the company's SMTP if one is set (Settings → «Mail»), otherwise through the platform's server.

### 2.8 Profile and security («Profil və təhlükəsizlik», /profile)
- **Tab «Profil və bildirişlər»:**
  - Fields: «Ad, soyad», «Vəzifə», «Telefon».
  - The email is read-only: «Emaili administrator dəyişə bilər.»
  - Mail switches: «Gündəlik xülasə» and «Xatırlatmalar maillə».
  - Click «Yadda saxla».
- **Tab «Təhlükəsizlik»:**
  - **«Şifrəni dəyiş»:** fill «Cari şifrə», «Yeni şifrə» (at least 8 characters, letters and digits) and «Yeni şifrənin təkrarı», then click «Şifrəni yenilə». Other sessions are closed.
  - **Turn on 2FA, «İki mərhələli təsdiq (2FA)»:**
    1. Click «2FA-nı qur».
    2. Scan the QR code with Google or Microsoft Authenticator. «Əl ilə açar» shows the key for manual entry.
    3. Type the 6-digit «Kod».
    4. Click «Təsdiqlə və aktivləşdir».
  - **Turn off 2FA:** type «Şifrəniz», then click «2FA-nı söndür».
  - **«Aktiv sessiyalar»:** type «Şifrəniz», then click «Digərlərini bağla» to log out other devices.
  - «Son girişlər» shows recent logins.
- Theme and language are not on this page. They are in the avatar menu.
- A forgotten password is reset from the login page.

## 3. The Trade (Deal): main business flow

A Trade always belongs to a project («Layihə»). Each Trade has a code (TR-YYYY-NNNN), a purchase currency and a sale currency, a seller and a buyer, and optionally a purchase contract and a sale contract.

The usual order of work:
1. Create the Trade.
2. Import the seller's invoice.
3. Run the 3 calculation steps: logistics, commission, conversion.
4. The buyer documents are generated.
5. Approval, if it is enabled.
6. The buyer pays.
7. We pay the seller.
8. Logistics invoices, payments and the act.
9. The profit is calculated.

The project board «Layihə idarəetməsi» (section 4) follows these facts automatically.

### 3.1 Create a Trade
- **Path:** «Layihələr» → open the project → button «Yeni sifariş». If the project has no Trades, the «Sifarişlər» tab shows «Sifariş yarat». Needs projects create.
- **Fill from an earlier order:** when the project already has an order (or another project has one with the same buyer and seller), the page opens with the question «Köhnə sifarişdən doldurulsun?». It shows the earlier order's buyer, seller, contracts, currencies and responsible person; with several orders one is chosen in «Hansı sifarişdən». «Bəli, doldur» fills the form with them; «Xeyr» leaves only the project's own sides. The code, name and date are always new, notes are not copied. Nothing is saved until «Yarat».
- **Form «Yeni sifariş», card «Sifariş»:**
  - «Kod»: automatic, editable, must be unique in the whole company, not only in the project. If it is taken, the error names the order, its project and the next free code, with the buttons «Sifarişə keç» and «Layihəyə keç» (they open in a new tab).
  - «Ad»: for example «Boya partiyası — oktyabr».
  - «Tarix».
  - «Alış hansı valyuta ilə olacaq»: the seller's invoice and the seller payments are in this currency.
  - «Satış hansı valyuta ilə olacaq»: the buyer's proforma, Commercial Invoice and payment are in this currency. Default RUB.
- **Sides block:**
  - «Satıcı tərəf»: pick the seller from CRM («CRM-dən seçin»). Its contract is not picked from a list: «Müqavilə faylı əlavə et» takes the file (PDF, Word, photo); AI reads it right after saving: the contract is made from it (or the one with the same number is linked), the file is kept on the contract, the **empty** fields of the company's CRM card are filled (tax number, address, director, bank…; what is already there is not changed), and for the buyer's contract its number, date and the buyer's name and address **as the contract writes them** go to the Trade's documents and their PDFs (CUSTOMER, Contract N, Cont. Date); text typed there by hand stays. The Trade's page says what was read and filled, or why not (then the file stays in the contracts tab). When a contract is already linked, the file is added to it and read the same way. Without the Claude API key the file is only kept. A file chosen by mistake is removed with the bin button beside it.
  - «Alıcı tərəf»: the same for the buyer.
  - A contract already linked (from the project or the earlier order it was filled from) is shown; ✕ («Müqaviləni ayır») unlinks it. On «Redaktə» a wrong file is removed with «Faylı sil», then «Yadda saxla»; also with the bin button in the Trade's contracts tab.
- **Right column:**
  - «Status»: «Hazırlanır», «İcrada», «Fakturalanıb», «Tamamlanıb», «Ləğv».
  - «Məsul şəxs».
  - «Qeydlər».
- Click «Yarat». Next step: import the seller's invoice.
- **Important:** the seller's invoice (import or «Fakturasız məbləğ») only needs the Trade's seller («Satıcı tərəf»); a purchase contract is optional. Without a seller the error is «Satıcının fakturası üçün əvvəlcə sifarişdə satıcını («Satıcı tərəf») seçin.»
- A contract cannot be changed on a Trade while invoices are tied to it. The message is «Bu müqaviləyə bağlı fakturalar var — əvvəlcə fakturaları silin.»

### 3.2 The Trade page
- **Header buttons:**
  - «Anbardan məxaric»: warehouse issue, needs warehouse create.
  - «Redaktə»: needs projects update.
  - Delete: needs projects delete. You must type the Trade code to confirm. The number of a deleted Trade is free again: the next new Trade of the same sides gets it. Deleting removes the seller invoices, buyer documents, incoming payments, seller payments (with fees), logistics invoices and payments, currency exchanges and Trade expenses. The bank movements are reversed.
- **Badges:** status, «Alış valyutası», «Satış valyutası», and the responsible person.
- **«Mənfəət-zərərə artıq daxildir.»:** a Trade brought in from the company's own report (its Excel register), whose money was already in the books from the bank statements. Its buyer payments, seller payments and logistics payments are bound to those bank operations; no new operation was made. The P&L, the balance, the cash flow and the founders' report leave it out, so nothing is counted twice; its page, documents and debts work as usual. Such a payment cannot be edited («Bu ödəniş bank çıxarışındakı əməliyyata bağlıdır, dəyişdirilə bilməz.»); deleting it, or the Trade, keeps the bank operation. The card also shows its **1C sale act** («1C satış aktı № … · date»): such a Trade is finished by that act, as 1C recognises the sale — not by a logistics act. Until it has one («1C satış aktı hələ yoxdur — ödənişlər avans sayılır.») its seller payments count as advances given (61) and the buyer's money as advances received (64).
- **Flow cards:** «Satıcı (məhsulu ondan alırıq)» → «Vasitəçi» (our company) → «Alıcı (məhsulu ona satırıq)».
- **«Maliyyə öhdəlikləri»:**
  - What we must pay («Ödəməliyik:») and what must be paid to us («Bizə ödəniləcək:»).
  - The buyer's status: «tam ödəyib» or «Alıcıya qaytarmalıyıq».
  - Our product obligation: «… dəyərində məhsul göndərməliyik».
  - The seller's obligations, and logistics.
- **Tabs (steps):**
  1. «Data»
  2. «Pul köçürmələri»
  3. «Logistika»
  - «₼ Maliyyə icmalı»
  - «Müqavilələr»
- **What is missing, in red:** under the steps, and the step itself turns red. «Müqavilə əlavə edilməyib: satıcı ilə, alıcı ilə» (no contract is linked on that side), «Mədaxil olmayıb» (no incoming payment of the buyer), «Logistika ödənilməyib: amount» or «Logistika tam ödənilməyib, qalıq: amount». A click opens the tab where it is added; the warning goes away by itself once it is there. A cancelled Trade shows none, and logistics is not asked for when the goods are delivered or were calculated without logistics.
- **Bottom of the page:** history, «Qeydlər», and the «Fayllar» attachments.

### 3.3 Tab «Data»
- **Section «Məhsul qiyməti formalaşdırma mərhələsi»** lists the seller invoices (proformas).
  - Header buttons: «Excel şablonu», «Fakturasız məbləğ», and, once an invoice exists, «Əlavə invoice yarat» and «Faktura import et».
  - An additional invoice carries the badge «Əlavə invoice».
  - Each invoice row has «Mərhələyə daxil ol» or «Aç», which opens its calculation page (3.5).
- **Section «Alıcı üçün sənədlər»** lists the buyer documents. Per document: «Bax» (view-only preview), «Redaktə et», «PDF», «Excel» (the same document as an Excel sheet: header, parties, the goods as numbers, totals as formulas, terms), «E-poçtla göndər» (needs projects update), and on a Commercial Invoice «Proformaya çevir». «Proformaya çevir» (asks first): the Commercial Invoice as it stands is added as the next proforma version (the proforma's number with « v2», « v3» …); the Commercial Invoice stays to be edited and issued again (its number, payments and history stay). A Trade can thus have several proformas; the earlier versions are kept as they were, and everything (amounts, reorder, number/date prompts, specification, packing list) follows the latest one. The button is also in the Commercial Invoice's header.
- **«E-poçtla göndər»** (in the document list and in the document's page header) opens a window with the letter ready:
  - It is sent from the user's **own** mailbox. Without one connected, the window says so and offers «Poçtu qoş» (menu «Poçt qutusu»); nothing is sent.
  - «Kimə» is filled with the buyer's e-mail (the counterparty card, then its contacts, shown as «Alıcının ünvanları:» to click). Several addresses are separated by commas; «Surət» is optional. Up to 10 each.
  - «Məktubun dili:» AZ, RU or EN writes «Mövzu» and «Məktubun mətni» in that language: the document, its number, date, amount (none for a packing list), the sale contract, and the user's name and company as signature. Russian is chosen for a specification or a buyer in Russia and the CIS, Azerbaijani for a buyer in Azerbaijan, else English. Both fields can be edited.
  - The document's PDF (as «PDF yüklə» gives it, from the last saved state) is attached; «Bax» previews it.
  - «Göndər» sends it. On success the row shows «E-poçtla göndərilib» with the time (the addresses on hover) and the send is in «Mail jurnalı». If the mail server refuses, nothing is marked sent and the window opens again with the letter; check the mailbox settings (an app password for Gmail, Yandex, Mail.ru).
- **Section «Proforma və Commercial Invoice məbləğləri»:**
  - «İlk məbləğ», «Cari məbləğ», «Dəyişiklik», and «Fərq (CI − proforma)».
  - «Dəyişikliklər» lists every change of the totals. «Ətraflı bax» on a change shows exactly which figures changed: the inputs of the calculation (logistics, commission, rate) and every changed line, before and after with the difference.
  - The buyer's position: «Alıcı bizə borcludur», «Alıcıya qaytarmalıyıq» or «Hesablaşma bağlanıb».
- **Seller-side adjustments, «Satıcı fakturasına düzəliş əlavə et»:**
  1. Fill the amount and «Səbəb (məs: satıcı az göndərdi)».
  2. Click «Əlavə et».
  - A negative amount lowers our debt to the seller (the seller refunds us). A positive amount raises it.
  - Adjustments can be edited («Düzəliş» → «Saxla») or deleted («Sil»).

### 3.4 Import the seller's invoice from any Excel
- **Path:** Trade → «Data» → «Satıcının fakturasını import et (istənilən Excel)». Needs projects create.
- No template is needed. The seller's own Excel file is uploaded as it is (.xlsx, .xls or .csv, up to 10 MB).
- **Steps:**
  1. Click «Excel və ya PDF fayllarını seçin (.xlsx, .pdf)» and choose one file or several (up to 10; choosing again adds more, ✕ removes one).
     - **Several documents:** the goods of all of them become **one** invoice (and so one proforma, specification and Commercial Invoice). The review shows a table «N sənəd oxundu — malların hamısı bir fakturada» with each document's number, date, lines and total; the «Proforma №» column says which document a line is from. The invoice's number joins theirs («10040 + 10041») and can be changed; its date is the latest of them; all files are attached to it. Different payment terms become parts of the whole. Different currencies give a warning: amounts are not converted, import that document separately. To get separate invoices, import the documents one by one.
     - If AI cannot read a document, the page names it; «Yenidən oxu» reads only what is missing.
  2. Set «Faktura tarixi» (not in the future).
  3. Click «Yüklə və analiz et».
  4. The review screen «Satıcının fakturası — yoxlayın və təsdiq edin» opens. Nothing is saved yet.
     - **«Proformaya ehtiyac varmı?»** at the top must be answered («Bəli» / «Xeyr»); nothing is chosen beforehand, the invoice cannot be created without an answer and the browser asks before the page is left. «Xeyr»: the proforma is not in the lists of documents (specification, Commercial Invoice and Packing List are). The answer can be changed later on the seller invoice's page, card «Alıcı üçün sənədlər», «Dəyiş». Invoices imported before this question show their proforma.
     - **«Faylı analiz etdim — bu sütunları götürdüm»:** for each field it shows which column was taken, «götürüldü» or «tapılmadı». You can choose another column, or «— yoxdur, əl ilə —».
     - Fields: «Proforma №», «№», «Product Code», «Description»*, «HS Code», «Quantity»*, «UOM», «Unit Price»*, «Total»*. If either Total or Unit Price exists, the other is calculated from Quantity.
     - «Proforma nömrəsi (sətirdə yoxdursa)»: type the number if the file has none. When no number is found inside the document (PDF, photo or Excel), the one in the file's name is filled in («Proforma PVF26077082.pdf» → PVF26077082) with the note «Sənədin içində nömrə tapılmadı — faylın adından götürüldü. Yoxlayın.». It is written on every line that has no number of its own. Changing «Quantity» or «Unit Price» on a line recalculates its «Total» (which can still be typed).
     - «Faktura tarixi» and «Valyuta». The currency shows «Fayldan götürüldü», or «Faylda valyuta tapılmadı — yoxlayın».
     - **Wrong document warning:** for a PDF or photo read by AI, «Diqqət: sənəd bu sifarişə aid olmaya bilər» appears when the document's seller is not the Trade's seller, or it is billed to a company other than the selected one (if that is another of the user's companies, it is named). The invoice is created only after ticking «Yoxladım, sənəd bu sifariş üçün düzgündür». Excel files are not checked: their parties are not read.
     - **Final amount warning:** if the final amount printed on the PDF is not the sum of its lines, «Final məbləğ sətirlərin cəminə bərabər deyil» shows both amounts, the difference (decrease or increase, with its percent) and the reason printed on the document (discount, freight, VAT…). «Bəli, hesabla» spreads the difference over the lines in proportion: «Unit Price» and «Total» of every line change so that the sum equals the final amount («Geri qaytar» undoes it). «Xeyr, belə qalsın» keeps the lines as they are. One of them must be chosen before confirming.
     - **Language of the payment terms:** «AZE», «RUS», «ENG», and under «Digər» French, Arabic, Italian, Chinese, Turkish. Choosing one lets AI translate the terms; the same choice is on the invoice page. It is saved with the form.
     - **«Satıcıya ödəniş şərtləri»:** the terms AI read from the PDF (e.g. 30% before production, 70% before shipping), one row per part: percent or amount, when it is due, and «Ödəniş tarixi». Optional; for Excel files it is typed by hand.
     - **«Məhsul sətirləri»:** an editable table. Red cells are empty or invalid and must be filled. Total and heading rows are removed automatically. Use «Sətir əlavə et» and «Sətri sil». Changing a column mapping above re-reads the rows from the file and loses manual edits.
  5. Click «Uyğundur — təsdiq et və yarat», or «Ləğv et».
- **Rules:**
  - All or nothing. If any row has errors, nothing is saved and the rows are listed.
  - One file uploaded alone may contain several proformas, through the «Proforma №» column. Each becomes its own invoice.
  - A proforma number that already exists in this Trade is not imported again.
  - The invoice's AZN value uses the CBAR rate of the invoice date. If the rate is missing, the invoice is not saved.
  - The uploaded file is attached to the invoice.
  - The Trade status becomes «Fakturalanıb».
  - «Excel şablonu» downloads an optional template.
- **Additional invoice, «Əlavə invoice yarat»:** a further seller invoice of the same Trade whose goods carry only our commission.
  1. Click «Əlavə invoice yarat». A window opens: choose the Excel or PDF file(s) and «Faktura tarixi», then «Yüklə və oxu».
  2. The file is read as in any import (AI reads a PDF) and the review page «Əlavə invoice — yoxlayın və təsdiq edin» opens. Besides the usual checks it asks only «Komissiya faizi» (filled in from the main invoice).
  3. Click «Uyğundur — təsdiq et və yarat».
  - There is no logistics: it is booked as 0 and the logistics step is not offered. The commission is worked as on any invoice: each line's Total × %.
  - The conversion rate and the column rounding are taken from the main invoice (the first non-additional seller invoice of the Trade in the same currency). Without one, the CBAR rate of the invoice date is used; if CBAR has no rate, apply the rate on the invoice page.
  - The buyer documents (proforma, specification, Commercial Invoice, packing list) are created at once. The commission and the rate can still be changed on the invoice page.
- **No-invoice amount, «Fakturasız məbləğ»:** used when only a total is known.
  1. Click «Fakturasız məbləğ».
  2. Fill «Nömrə (istəyə bağlı)», «Faktura tarixi», «Valyuta» and «Total».
  3. Click «Daxil et».
  - No goods lines are created and no buyer documents are generated. On its page you type the final amount to the buyer in step 0, «Yekun məbləğ (bütün xərclər daxil)». A change of that amount needs «Dəyişmənin səbəbi», which appears in the reconciliation act. The logistics, commission and rates are only stored for information.

### 3.5 Page «Məhsul qiyməti formalaşdırma mərhələsi» (seller invoice page)
- **Opening it:** Trade → «Data» → click the invoice, or «Mərhələyə daxil ol».
- **Header:** «Satıcının fakturası № …», the seller, the date and the Trade.
- **Header buttons:**
  - «Excel» and «PDF»: export the calculation.
  - «Anbara qəbul et»: receive the goods into the warehouse. Needs warehouse create. Once received it reads «Anbarda: №».
- **Card «Satıcıya ödəniş şərtləri»:** the parts of the seller's payment, each with its amount, date and state («Gözləyir», «Qalıq», «Gecikir», «Ödənilib»). «Dəyiş» (needs projects update) edits the text, parts and dates. Payments to the seller on the Trade cover the parts in order. A part with a date reminds the Trade's responsible person (else the admins) on the days set in «Ödəniş xatırlatmaları»; by default 3 days before and on the day. A part without a date does not remind.
- **Top cards:**
  - «Satıcının fakturası».
  - «Alıcıya fakturamız»: the proforma total, with a link. If it was made with an old calculation it warns «Köhnə hesablama ilə … Sənəddə yeniləyin.»
  - «Sətir / miqdar».
  - «Müqavilə».
  - «Status»: a select with «Qaralama», «Təsdiqlənib», «Ödənilib», «Ləğv». Changing it needs projects update.
- **AZN view:** «AZN ilə göstər» shows the totals in AZN at the CBAR rate of a chosen «CBAR kursu tarixi». «AZN-i gizlət» hides them.
- **Order of sections:**
  1. Approval, if enabled.
  2. «Faktura daxili navlun və endirim».
  3. «Hesablama addımları»: the 3 step cards.
  4. The calculation table.
  5. «Alıcı üçün sənədlər».
  6. History, «Fayllar», and «Fakturanı sil» (needs projects delete; it also deletes the invoice's buyer documents).
- **Permission:** all edits on this page need projects update.

#### 3.5.1 Freight and discount («Faktura daxili navlun və endirim · məcburi deyil»)
This is for freight and discounts written on the seller's own invoice. It is separate from our logistics cost in step 1.
1. Click «Əlavə et».
2. Choose «Endirim necə verilir»: «Faiz» or «Məbləğ», and type the discount. Type «Navlun» if there is freight.
3. Click «Tətbiq et».
- Both are spread across the goods in proportion to Total. Commission and Total-based logistics are recalculated.
- To restore the seller's original prices, leave both fields empty and click «Tətbiq et».

#### 3.5.2 Step 1, «Logistika xərci»
- **Change it:** click «Dəyiş» on the card (or fill the form if it is still «Gözləyir»).
  1. «Xərcin növü»: «Proqnoz» (forecast) or «Dəqiq» (actual).
  2. «Necə daxil edilsin»: «Ümumi məbləğ» or «Hər məhsul üzrə».
     - «Ümumi məbləğ»: one amount, split by each line's share of Total.
     - «Hər məhsul üzrə»: click «Məhsullar üzrə daxil et (N)». In the window «Məhsullar üzrə logistika xərci», enter an amount and currency per line. All lines must use **the same currency**. «Hamısına … seç» fills it for all lines.
  3. Type «Ümumi logistika xərci» and choose «Valyuta». Another currency is converted to the invoice currency at the CBAR rate of the invoice date.
  4. Click «Bölüşdür və yadda saxla».
- **Delete it:** the trash icon, «Logistika xərcini sil».
- Not allowed on a cancelled invoice.

#### 3.5.3 Step 2, «Komissiya faizi»
- **How to change the commission percentage:**
  1. Open the Trade → «Data» → open the seller invoice («Məhsul qiyməti formalaşdırma mərhələsi»).
  2. On card 2, «Komissiya faizi», click «Dəyiş».
  3. Type the new value in «Bizim komissiya faizimiz» (0–100, up to 4 decimals, for example 3,5). The preview shows «Cəmi komissiya:».
  4. Click «Tətbiq et».
- Formula: each line's commission = Total × percent («Hər sətir: Total × faiz»). It is independent of logistics.
- Remove it with the trash icon, «Komissiyanı sil».
- The proforma and specification are **not** rewritten automatically after a change. Open the document and click «Hesablamadan yenilə» (see 3.6).

#### 3.5.4 Step 3, conversion («EUR → RUB konvertasiya»)
The card title is "‹purchase currency› → ‹sale currency› konvertasiya", for example «EUR → RUB konvertasiya». The subtitle is «Fakturanın kəsiləcəyi tarixə görə».
- **Set or change it:**
  1. Click «Dəyiş».
  2. Set «Fakturanın kəsiləcəyi tarix»: the date our invoice to the buyer will be issued.
  3. Choose «Kurs mənbəyi»:
     - «CBAR kursu»: the CB rates of both currencies for that date are loaded automatically. Not possible for a future date: «Gələcək tarix üçün CBAR kursu hələ yoxdur — proqnoz daxil edin.»
     - «Proqnoz»: type «Proq EUR» and «Proq RUB» (AZN per 1 unit). The ratio is shown.
  4. Click «Tətbiq et».
- **Override the rate by hand:** click the pencil «Kursu dəyiş», type «Yeni kurs», then click «Saxla». The card then shows «Əl ilə düzəldilib, hesablanan: …». This rate is used in all RUB amounts and reports.
- **Round the rate:** click «Round», choose the number of decimal digits, then click «Tətbiq et». The digits can also be chosen in the conversion form itself, before the rate is applied; for RUB the form starts with 2 digits, as the company's Excel does (ROUND(EUR / RUB; 2)). «—» keeps the rate unrounded. The card then shows «Yuvarlaqlaşdırılıb, hesablanan: …».
- **Remove it:** the trash icon, «Konvertasiyanı sil».

#### 3.5.5 The calculation table
- **Columns:** «Proforma N», «N», «Product Code», «Description», «HS Code», «Quantity», «UOM», «Unit Price», «Total/EUR».
- **Calculated columns,** grey until their step is done:
  - «Logistics» (H × logistika / H cəm)
  - «UNIT PRICE+LOG» ((I + H) / E)
  - «Commission %» (H × faiz)
  - «UNIT PRICE CCL EUR» ((K + I + H) / E)
  - «TOTAL PRICE CCL EUR» (L × E)
  - «UNIT PRICE RUR» (L × rate)
  - «TOTAL PRICE RUR» (N × E)
  - Rounded «UNIT PRICE RUR» (ROUND(N; 2)) and «TOTAL PRICE RUR» (P × E), shown in yellow.
  - The formula is printed under each calculated header.
- **Click for the formula:** click any number to see how it was calculated, with the formula and the figures. The text reads «Hər hansı rəqəmin üstünə klikləyin — onun necə hesablandığı (düstur və rəqəmlər) göstəriləcək.»
- **Round a column:** each calculated column has its own «Round» button in the header. Click it, choose how many digits after the comma (0–4) under «Vergüldən sonra neçə rəqəm olsun?», then click «Tətbiq et». All lines of the column are rounded and the later columns are calculated from the rounded figures. The button then shows the digits (e.g. «Round: 2»). To undo, open it again and click «Yuvarlaqlaşdırmanı ləğv et». The seller's own «Unit Price» and «Total» are not rounded.
- **Hand overrides:**
  1. Click «Hesablanan sütunları redaktə et».
  2. Type over a cell. Only cells you change count as typed by hand. Later columns are calculated from your figure.
  3. Click «Yadda saxla».
  - Cells typed by hand carry a dot («Əl ilə yazılıb»). The bar says «N xana əl ilə yazılıb — düstur əvəzinə o rəqəm götürülür.»
  - Empty a cell to return it to the formula.
- **Edit the seller's original lines:** click «Sətirləri redaktə et». The window «Məhsul sətirlərinin redaktəsi» has «Product Code», «Description», «HS Code», «Quantity», «UOM» and «Unit Price». Total = Quantity × Unit Price, or typed. Add lines with «Sətir əlavə et», remove them with «Sətri sil», then click «Yadda saxla».
  - Lines are renumbered from 1. Freight, discount, logistics and commission are recalculated.
  - At least one line must remain.
  - Only for imported seller invoices, not «Fakturasız».
- **Order of the goods:** drag a line by the dots beside its N (or focus the dots and press ↑ / ↓). It is saved at once and the lines are numbered 1, 2, 3… again; no figure changes. The dots are in the «Sətirləri redaktə et» window too (saved with «Yadda saxla»). The system asks «Digər sənədlərdə də bu sıralama olsun?»: «Bəli, hamısında» puts the goods in the same order on all documents of this invoice (seller's invoice, proforma, specification, Commercial Invoice, and a Packing List with one row a product; one grouped by pallets keeps its rows); «Xeyr, yalnız bu sənəddə» changes only this one; «Ləğv et» saves nothing. On the documents the question comes on «Yadda saxla».
- Existing documents' lines are refreshed with «Yenilə» on the document.

### 3.6 Buyer documents (proforma, specification, Commercial Invoice, Packing List)
- **The documents:**
  - «Proforma Invoice»: the proforma to the buyer, in English.
  - «Спецификация»: the specification to the contract, in Russian.
  - «Commercial Invoice»: in English.
  - «Packing List»: pallets and weights, in English.
- **When they are created:** automatically, once all 3 steps (logistics, commission, conversion) are applied on an imported seller invoice. For an «Əlavə invoice» they are created right after the import (logistics 0, commission, the main invoice's rate). If some are missing or were deleted, click «Hesablamadan yarat» in «Alıcı üçün sənədlər». They are not made for «Fakturasız» amounts.
- **Where they are:** on the invoice page and on the Trade «Data» tab. Buttons «Bax», «Redaktə et», «PDF».
- **View-only preview («Bax»):** the PDF opens in a window over the page, marked «Yalnız baxış». The window has «Yeni tabda» (open in a new tab), «PDF» (download), «Redaktə et» and «Bağla».
- **Calculation steps on the proforma and the Commercial Invoice:** the edit page has the same three cards as the seller's invoice, «Logistika xərci», «Komissiya faizi» and «EUR → RUB konvertasiya» (date, CBAR or forecast rates, «Round»), and «Round» on the columns. The table follows at once. They belong to this document only and are kept when it is saved. A rate taken from the CBAR or forecast figures is rounded to 2 digits for RUB; the other columns are not rounded (only shown with 2 digits) except the final unit price, as in the company's Excel.
- **Advance on the Commercial Invoice («Alıcının avansı»):** what the buyer paid beforehand stays at the proforma's rate and only the rest is converted at the invoice's rate. «Avans» starts from the buyer's payments on the order (on a document already saved, click «Avans kimi götür»), «Proformanın məzənnəsi» from the proforma; both can be typed. Advance ÷ proforma rate = the part already covered; the rest × new rate + the advance = the final sum; the unit price = the final sum ÷ quantity, rounded to 2 digits. «Ödənilməlidir» is what is left to pay. Without an advance, or with the same rate, the price is ROUND(unit price × rate; 2).
- **Own design:** a company may have its own layout of the proforma, the specification, the Commercial Invoice and the Packing List (set up by the platform). Then «Ayarlar» → «Şirkət» also has «Möhür» and «İmza»: the uploaded images are put on these PDFs; tick «Yüklənib — PDF-dən çıxar» and save to take one off. Such a company may also have standard payment and delivery terms: every new document starts with them, and they can be changed on the document itself.
- **Editing a document** («Redaktə et», needs projects update). It is an editable copy, and the PDF is always made from the last saved state.
  - Header: «PDF-ə bax», «Excel yüklə» (the document as an Excel sheet laid out like its PDF), «PDF yüklə».
  - **Number or date changed on the Commercial Invoice:** «Yadda saxla» asks «Bu dəyişiklik digər sənədlərdə də olsun?», showing the old and the new value and the documents of the same invoice (Packing List, specification, proforma) with a tick each. Those that had the same value are ticked; one with its own number (usually the proforma) is not, and can be ticked. «Bəli, işarələnənlərdə də» changes them too, «Xeyr, yalnız bu sənəddə» only the Commercial Invoice, «Ləğv et» saves nothing.
  - «Rekvizitlər»: number, date, contract and so on. «Başlıqdakı şirkət adı» appears in capitals at the top left of the PDF.
  - «Tərəflər»: «SELLER» and «CUSTOMER» text blocks (each line is a PDF line), and «Signature». The signature comes automatically from the director in the company settings and the CRM card.
  - «İmzalar»: Russian signature blocks on the specification.
  - «Sətirlər və hesablama» (Proforma Invoice and Commercial Invoice): the whole calculation table, from the seller's price to TOTAL PRICE in the sale currency. Every cell can be typed: quantity, price, logistics, commission and all computed columns.
    - While a figure is typed, the columns that depend on it are recalculated at once. «Logistika xərci», «Komissiya faizi» and «Məzənnə» above the table recalculate all lines.
    - «Avtomatik hesablamanı dayandır» stops this: only the typed cell changes. «Avtomatik hesablamanı davam etdir» switches it on again. The choice is saved with the document.
    - **Order of the goods:** drag a line by the dots beside its № (or ↑ / ↓ on the dots), then «Yadda saxla»; the PDF follows. The same on the Спецификация. Another order alone does not ask for «Hesablamadan yenilə».
    - A cell typed by hand has a dot. Emptying it, or «Düsturlara qaytar», brings the formula back.
    - Only this document changes; the seller's invoice and its calculation stay as they are.
    - **The debt to the seller follows it:** when the quantity or the purchase price (unit price / total in the seller's currency) is corrected on the proforma or the Commercial Invoice, the same difference is written as a correction of the seller's invoice and our debt to the seller changes. The same correction on both documents counts once. Changing only our selling price (rate, commission, «Round») does not change the debt to the seller.
  - «Sətirlər» (Спецификация): description, quantity, unit and price. Amount = quantity × price. Add with «Sətir əlavə et», move by dragging the dots beside № or with «Yuxarı», remove with «Sətri sil».
    - **«Sətir təsvirləri»** (a line under each good's name, e.g. «самоклеящаяся плёнка в рулонах»): the button asks «Hər məhsulun adının altına onun növü yazılsınmı?». «Bəli, AI ilə yaz» lets the AI guess the kind of each product from its name, and a field appears under every description to check or correct it; «Xeyr» leaves the document as it is. «AI ilə yenidən yaz» guesses again, «Təsvirləri sil» removes them. Nothing is kept until «Yadda saxla». On the PDF the name and its description are two rows in one line, the other cells span both. «Hesablamadan yenilə» keeps the description of a good with the same name. Needs the Claude API key (Ayarlar → AI).
  - Totals: «Freight», «Insurance», own rows with «Sətir əlavə et» (a name and an amount, negative for a discount; on the PDF between Insurance and TOTAL, up to 10), «Əlavə qeyd (PDF-də görünür)», and the amount in words «Sözlə:».
  - Click «Yadda saxla». Changes are kept in the history below.
- **Refreshing from the calculation:**
  - If the lines differ from the current calculation, the banner offers «Hesablamadan yenilə». It rewrites the lines; manual line edits are lost, and the requisites stay.
  - **Paid / To be paid:** once a payment of the buyer is entered on the order, the Commercial Invoice shows it by itself: its PDF has the rows «Paid (currency)» and «To be paid (currency)» and the edit page «Ödənilib» / «Ödənilməlidir». Nothing has to be saved again: every new, changed or deleted payment is there the next time the PDF is opened (an already downloaded file does not change). A payment in another currency is shown in its own currency and counted at the CBAR rates of its day; without that rate the amount left is not printed. Several Commercial Invoices on one order are paid off in the order of their dates.
  - On the Commercial Invoice, «Spesifikasiyadan yenilə» rewrites it from the specification or proforma.
- **Changing the Commercial Invoice amount:**
  - The page shows «Proforma cəmi» and «fərq».
  - A reason is required: «Səbəb (məs: alıcı miqdarı dəyişdi)».
  - The option «Satıcının fakturasına da eyni nisbətdə düzəliş yaz» also records a seller-side adjustment.
  - The difference is recorded and appears in the reconciliation act.
- **Delete a document:** needs projects delete. It can be created again from the invoice.

### 3.7 Packing List and «AI ilə düzəlt»
- **Our PL form:** the Packing List is created with the proforma as a table in the company's own PL layout: «No | Description | HS Code | QTY | UOM | Netto (kg) | Brutto (kg) | N of Pallets», one row per product of the proforma (HS code, quantity and unit filled from it).
  - The user fills Netto, Brutto and the number of pallets per row and clicks «Yadda saxla».
  - Row «TOTAL»: if left empty, the PDF shows the sums of the rows (Netto, Brutto, pallets).
  - The PDF: company name, «PACKING LIST», Inv. Number / Inv. Date / Contract N / Cont. Date, SELLER / BUYER, the table, TOTAL, Signature and Date.
  - In a company's own design the table goes on over the pages, and under it come the sums of net and gross, «Total Nr of Rolls» (or pallets), «Net Weight», «Gross Weight», the signature box, the signature and the stamp; with more than 10 columns the page lies on its side.
  - «Proforma ilə yoxlama» (an expandable block) compares the quantities with the proforma.
  - «Standart formaya qayıt» resets the list to the proforma's products.
  - Old lists that were kept by pallets open in the same form automatically.
- **From the manufacturer's files with AI**, section «İstehsalçının Packing List-indən — AI ilə»:
  1. Drop or select files under «Faylları buraya atın və ya seçin». PDF, images (PNG, JPG) or Excel are accepted, up to 10 files, 20 MB each.
  2. Click «AI ilə düzəlt».
  3. The job runs in a queue. The statuses are «Növbədədir…», then «Claude siyahını oxuyur və bizim formaya salır…». You may close the page; the result appears there when it is ready.
  - The result keeps all the manufacturer's columns and rows, under our header and requisites, with the signature at the bottom.
  - It is then an editable «Packing List cədvəli»: columns («Yeni sütun», «Sütunun adı», «Sütunu sil») and rows («Sətrin növü»: «Məhsul», «Ara cəm», «Qeyd»; «Altına sətir əlavə et», «Sətri sil»). Click «Yadda saxla».
  - «AI dəyişikliyini geri al» undoes the AI's change.
  - «Standart formaya qayıt» returns to our PL form with the proforma's products.
  - Requires a Claude API key in Settings → «AI» (13.8). Without it: «Claude API açarı daxil edilməyib.»
  - Only one AI job per document at a time. Needs projects update.

### 3.8 Invoice approval (only if enabled)
- The approval flow is switched on by the platform. It is off by default; when it is off, the invoice page has no approval block.
- When it is on, the block «Təsdiq» appears on the seller invoice page.
  - **Send for approval:** click «Fakturanı təsdiqə göndər». This needs all 3 steps done and a buyer proforma. Otherwise the reason is shown, for example «Əvvəlcə 3 addımı tamamlayın: logistika, komissiya, RUB konvertasiyası.» or «Alıcı üçün proforma faktura yoxdur.»
  - **Order:** approvers decide in order («Təsdiq addımları»). The current approver sees «Sizin qərarınız gözlənilir». They click «Təsdiqlə», or «Geri qaytar» with a «Şərh» (required when returning).
  - **Notifications:** each approver gets a bell and email notification. The sender is notified when the invoice is returned. The status «Geri qaytarılıb» shows a returned invoice.
  - **Withdraw:** «Sorğunu geri çək».
  - Documents stay editable during approval.
- Approvers are set in Settings → «Təsdiq axını» (13.7). If none are set: «Təsdiq axını qurulmayıb: Tənzimləmələr → Təsdiq axını.»

### 3.9 Tab «Pul köçürmələri» (buyer payments and seller payments)
- **Summary:** «Gözlənilən (Commercial Invoice)» — the expected amount and «Qalıq» follow the Commercial Invoice; until one exists the card is «Gözlənilən (proforma)» and follows the proforma — «Daxil olub», «Qalıq», «Artıq ödəniş», and the AZN equivalent at CBAR («Hər ödəniş öz tarixinin CBAR kursu ilə»).
- **Buyer payment, «Alıcıdan gələn ödənişlər»** (needs bank create):
  1. Click «Gələn ödəniş əlavə et».
  2. Fill «Tarix», «Valyuta», «Məbləğ», «Daxil olduğu bank hesabımız» (an account in the same currency), «İstinad / ödəniş tapşırığı №» and «Təyinat».
  3. Optionally set «Bankın kursu» if the bank used a different rate.
  4. Click «Mədaxili qeydə al».
  - The payment also appears in «Bank əməliyyatları» and the account statement.
  - Delete it with «Ödənişi sil» (needs bank delete). The bank movement is removed too.
- **Seller payment, «Satıcıya ödənişlər»** (needs bank create):
  1. Click «Ödəniş et».
  2. Fill «Köçürmə tarixi», «Ödəniş valyutası», «Məbləğ» (the remaining debt «Qalıq borc» is shown) and «Silinəcək bank hesabımız».
  3. If the account currency differs, type «Bankın kursu: 1 …». The form shows «Ödəniş (bank kursu ilə)» and «CBAR ilə fərq».
  4. «Bank komissiyası» is pre-filled from the bank fee rule in force on that date (percent, minimum and maximum; see 13.10). It can be changed, and «qaydaya qaytar» restores the rule value.
  5. Choose «Komissiya hansı hesabdan ödənilsin»: the TuranBank manat account is chosen by default (also for logistics payments); any other account can be picked. When that account is in another currency (e.g. a EUR payment with the fee taken in manats), the fee is typed in that account's currency — exactly what the bank took; the buttons beside «Bank komissiyası» (e.g. «EUR» / «AZN») choose the currency it is typed in. In the payment's currency it is converted at CBAR, or «Bank kursu ilə hesabla» with «Komissiya üçün bankın kursu». The same works for logistics payments.
  6. Click «Ödənişi icra et».
  - The fee is booked in «Xərclər» as «Bank komissiyası».
  - Edit with «Ödənişi redaktə et» (bank update); everything is recalculated.
  - Cancel with «Ödənişi ləğv et» (bank delete). The account debit and the fee are removed.
- A missing CBAR rate stops the save.

### 3.10 Tab «Logistika» (logistics invoices, payments, acts)
- **«Fakturada qeyd olunan logistika ödənişi»:** the planned logistics of each seller invoice: from step 1, or, when «Logistika xərci» was changed in the calculation table of the Commercial Invoice (else of the proforma), the figure from there. The card then says which document it comes from and what the seller's invoice has; the seller's invoice itself does not change. The obligations, the profit and the reports use the same figure. If the logistics cost is changed on the seller's invoice later, that newer figure counts until the document is saved again. Shows «Qalır», «Plandan artıq» or «Tam invoys edilib».
- **Add a logistics invoice:**
  1. Click «Logistika invoysu əlavə et».
  2. Fill «Logistika şirkəti» (from CRM), «Invoys nömrəsi», «Invoys tarixi», «Ödənişin məbləği», «Valyuta» and «Hansı fakturanın logistikası».
  3. Optionally tick «Logistika aktı varmı? Əlavə et» and fill «Akt nömrəsi», «Akt tarixi» and «Aktın sənədi» (PDF or image).
  4. Choose the payment timing under «Köçürmə»:
     - pay on the date now;
     - or «Başqa tarixdə»: a future date keeps the invoice unpaid and adds a reminder («Xatırlatma əlavə olunacaq»).
  5. Choose «Köçürmə şərtləri»: «Hamısı rubl ilə», «Hamısı avro ilə» or «Başqa şərtlərlə». The last splits into parts («Hissə əlavə et»), each with «Ödəniş tarixi», «Ödənilən məbləğ», «Valyuta», «Bank hesabı», «Bankın kursu», «Bank komissiyası» and «Komissiya bu məbləğə daxildir».
  6. Click «Əlavə et və ödə», or «Əlavə et».
- **Per logistics invoice:**
  - «Ödəniş et»: pay the remainder.
  - «Xatırlatma»: set a reminder for a transfer date.
  - «Akt əlavə et»: «Akt nömrəsi», «Akt tarixi», «Aktın sənədi», then «Yadda saxla».
  - «Redaktə et»: change the invoice itself — carrier, number, date, amount, act (number, date, document). With payments its currency stays and the amount cannot go below what is paid (projects update).
  - The pencil on a payment row («Ödənişi redaktə et»): change its date, amount, account, bank rate and fee (also the fee's account and currency); the old bank movement and fee are replaced by the new ones (bank update).
  - «Hissəni ləğv et»: cancel one payment part (bank delete).
  - Delete the invoice: projects delete; its payments and bank movements go with it.
- **Profit:** the date of the last logistics act is the «Akt tarixinə» stage of the profit calculation.

### 3.11 Tab «₼ Maliyyə icmalı»
- **«Valyuta üzrə vəziyyət»:** per currency, «Ödəməliyik», «Sifariş üçün alınıb», «Xərclənib», «Əldə qalıb», and «Daha alınmalı» or «Artıq alınıb». It is linked to «Valyuta alış-satışı» when a Trade is chosen there; the button «Valyuta alış-satışı» opens the popup (see 9.3).
- Exchange-rate results of the Trade.
- **«Maliyyə əməliyyatları»:** all incoming payments, seller and logistics payments, bank fees, expenses and currency exchanges by date («Daxil» / «Çıxış»).

### 3.12 Tab «Müqavilələr»
- Shows two cards, both named «Alqı-satqı müqaviləsi»: «satıcı ilə» (with the seller) and «alıcı ilə» (with the buyer): amount, AZN, date, attached documents, and «Müqavilə kartı (PDF)». «AI ilə oxu» beside a contract file reads it again: fills the empty CRM fields and the documents (see 3.1).
- **To read a contract:** click «Bax» beside its file — it opens in a window over the page, nothing is downloaded. Clicking the file name downloads it. «Bax» is there for PDFs and pictures in every «Fayllar» list too; Word and Excel files can only be downloaded.
- If none is chosen it says «Seçilməyib.» Use «Müqavilə seçin», or the Trade's «Redaktə».

### 3.13 Profit of a Trade
- **Where:** «Analitika» → «Hesabatlar» → «Mənfəətin hesablanması» → project → Trade.
- **Stages:**
  1. «Proqnoz»: at the forecast rates.
  2. «Akt tarixinə»: CBAR on the last logistics act date.
  3. Exchange-rate differences and net profit after the seller payment.
  4. «Yekun»: bank rates against CBAR, plus other Trade expenses.
- Unpaid parts use today's CBAR and are marked «təxmini».
- Stage badges: «Proforma yoxdur», «Proqnoz», «Akt daxil edilib», «Ödənişlər davam edir», «Bağlanıb».

## 4. «Layihə idarəetməsi» (project board of Trades, /workflow)
- **Purpose:** a board of all Trades, separate from «Layihələr». Each Trade is a card that moves through steps. Needs projects view to see it and comment; every other card action needs projects update.
- **Header buttons:**
  - «Yenilə»: re-reads the system facts now.
  - «Təqvimə qoş»: personal calendar link.
  - «Addımlar»: step settings, needs settings update.
- **Company picker** (if you have several companies): «Bütün şirkətlər» or one company. «Mənim üçün həmişə bütün şirkətləri göstər» (or «…bu şirkətdən göstər») saves your default.
- **Counters and filters:**
  - Counters: «Açıq», «Gecikən», «Məndə».
  - Search «Sifariş, alıcı, satıcı, layihə…».
  - «Məsul».
  - «Yalnız məndə olanlar», «Gecikənlər», «Bütün bitənlər». By default only finished cards from the last 30 days are shown.
  - «Tətbiq et», «Təmizlə».
- **Views:**
  - «Lövhə»: Kanban, one column per step, with the count and the WIP limit. The limit is a visual warning only.
  - «Təqvim»: step deadlines, Trade targets 🏁 and card items.
  - «Siyahı»: columns «Addım», «İndi görüləcək iş», «Kimdə», «Növbəti», «Vaxt».
  - «Statistika»: KPIs such as «Açıq sifarişlər», «Gecikən addımlar», «48 saatda bitməli», «Vaxtında bitən addımlar»; charts; and the table «İşçilər üzrə KPI».
- **Default steps:** «Başlanğıc», «Qiymət və sənədlər», «Ödənişlər», «Daşınma və bağlanış», «Tamamlandı». Each has a duration in working days (Mon–Fri) and a checklist.
- **Automatic movement:** cards move forward when the system sees the facts: invoice import, payments, act and so on. Checklist items marked ⚡ («sistem yoxlayır») tick themselves. They cannot be unticked or deleted by hand.
- **Moving a card by hand:**
  - Drag it to another column, or use «Addımı dəyiş» → «Keçir» in the card.
  - Moving **forward** is refused while required items (*) of the current step are open. Moving backward is always allowed.
  - Users with settings update can tick «Tamamlanmamış məcburi işlərə baxmadan keçir».
  - A card moved by hand is locked 🔒 («Əl ilə yerləşdirilib — sistem bu addımdan özü keçirmir»). The system no longer moves it.
- **In the card (click it):**
  - Step stepper with times, «Son müddət», «Sifarişin hədəfi», and «Sifarişi aç».
  - **Hand over, «Hazırda kimdədir»:** choose «Kimə ötürülsün…», optionally write «Qeyd (istəyə bağlı): nə edilməlidir», then click «Ötür». The person gets a reminder and an email.
  - **«Növbəti addımı edəcək»:** choose a person (default «Addımın öz icraçısı»), then click «Saxla».
  - **Checklist «… addımının işləri»:**
    1. Click «+ İş əlavə et».
    2. Fill «Nə edilməlidir?».
    3. Choose the step and «Kim edəcək…».
    4. Set «Son tarix».
    5. Optionally tick «Məcburi (bitmədən addım keçmir)».
    6. Click «Əlavə et».
    - Manual items can be ticked and deleted.
  - **«Kimdə nə qədər qaldı»:** time per person.
  - **«Prioritet və tarixlər»:** «Prioritet», «Bu addımın son müddəti», «Sifarişin bitmə hədəfi», then «Yadda saxla».
  - **«Şərhlər və tarixçə»:** write in «Şərh yazın…», optionally choose people in «Bildiriş göndər», then click «Göndər».
- **Reminders:** a deadline today or tomorrow, a late step, a hand-over or a comment creates a reminder and email for the assignee.
- **Personal calendar (ICS):**
  1. Click «Təqvimə qoş».
  2. Click «Təqvim linkimi yarat».
  3. Click «Kopyala».
  4. Add the link to Google Calendar, Outlook or iPhone.
  - «Yeni link yarat (köhnəsi işləməz)» replaces the link. Anyone with the link sees your work, so keep it private.
- **Step settings** («Addımlar», /workflow/settings, needs settings update). Per step:
  - «Addımın adı» and «Rəng».
  - «Son addım»: exactly one step.
  - «Müddət (iş günü)» and «Eyni anda limit (WIP)».
  - «Bu addımı adətən kim edir».
  - «Sistem bu addımı bitmiş sayır, əgər»: a system fact, or manual only.
  - «Görüləcək işlər»: one per line; a leading «*» marks it required.
  - «Addım əlavə et», «Yuxarı», «Aşağı», «Sil», then «Yadda saxla».
  - 2–30 steps are allowed. A step that holds cards cannot be deleted. New checklists apply to new cards only.

## 5. Projects and tasks

### 5.1 «Layihələr» (/projects, needs projects view)
- **List:** cards («Kartlar») or a list («Siyahı»); «Hamısı» or «Mənim»; search «Kod, ad, şirkət…»; filter «Menecer». Excel and PDF export need projects export.
- Each card shows the seller → buyer, the number of Trades and the manager.
- **Create a project:** click «Yeni layihə» (projects create).
  - «Kod» (auto, PRJ-YYYY-NNNN), «Layihənin adı», «Təsvir».
  - Seller and buyer, with contracts, like the Trade sides.
  - «Başlama», «Bitmə», «Məbləğ» (the project's budget), «Valyuta».
  - «Komanda».
  - «Status»: «Planlaşdırılıb», «Aktiv», «Dayandırılıb», «Tamamlanıb», «Ləğv edilib».
  - «Prioritet»: «Aşağı», «Orta», «Yüksək», «Kritik».
  - «Menecer».
  - Click «Yarat».

### 5.2 Project page
- **Header buttons:**
  - «Redaktə».
  - «Yeni sifariş».
  - Delete: if the project has Trades, you must type the project code. Its Trades are deleted with everything that belongs to them, and the bank movements are reversed. Tasks remain.
- **Tabs:**
  - «Sifarişlər» (default).
  - «Maliyyə»: «Büdcə (AZN)», «Faktiki xərc», «Daxilolma», bank operations, logistics costs. Needs bank or logistics view.
  - «Tapşırıqlar»: task Kanban.
  - «Fayllar və tarixçə».

### 5.3 Tasks (/tasks, no menu item of its own)
- **Reach it** with `n t`, a project's «Tapşırıqlar» tab, the dashboard «Gecikən tapşırıqlar» tile, or search.
- **Views:** «Kanban», «Siyahı», «Təqvim», «Gantt».
- **Filters:** «Layihə», «Məsul», «Status», «Prioritet», «Son tarix» («Gecikmiş», «Bu gün», «7 gün ərzində», «Tarixsiz»).
- **Task form:**
  - «Başlıq», «Təsvir», «Layihə», «Məsul şəxs».
  - «Status»: «Görüləcək», «İcrada», «Yoxlamada», «Tamamlandı».
  - «Prioritet», «Başlama», «Son tarix», «Plan (saat)».
- **Task page:**
  - «Tamamla».
  - «Yoxlama siyahısı»: add with «Yeni bənd…».
  - «Şərhlər».
  - «Vaxt qeydi»: date, hours, «Qeyd», then «Qeyd et». Shows «Plan / fakt».
  - «Tapşırığı sil».
- The assignee may complete, move, tick the checklist and log time even without projects update.

### 5.4 «Öhdəliklərim» (/obligations, needs projects view)
- A read-only summary across all Trades, per currency and never converted.
- **The four cards:**
  - «Ödəməli olduğum»: what I owe sellers and logistics, and the loans taken from a founder or another company of ours.
  - «Məhsulla təmin etməli olduğum»: goods I owe paying buyers.
  - «Mənə gəlməli ödənişlər»: buyers' remaining debt, and the loans given to another company of ours.
  - «Mənə təhvil verilməli məhsul»: goods paid sellers owe me.
- «Ətraflı bax» opens the project's Trades.

## 6. CRM (/counterparties, needs CRM view)
- **Types:** «Müştəri» (we sell to them), «Təchizatçı» (we buy from them), «Müştəri və təchizatçı», «Logistika şirkəti».
- **List:**
  - Tabs «Hamısı», «Müştərilər», «Təchizatçılar», «Logistika şirkətləri».
  - Totals «Bizə borcludurlar» and «Biz borcluyuq».
  - Search «Ad, VÖEN, email, telefon, etiket…».
  - Filters «Növ», «Şəxs», «Balans».
  - Row icon «Hərəkətlər» opens the ledger.
  - Buttons «Müştəri», «Təchizatçı», «Logistika» (create) and «Import».
- **Form:**
  - «Əsas məlumatlar»: «Növ», «Şəxs» («Hüquqi şəxs» or «Fiziki şəxs»), «VÖEN», «Hüquqi ad / Ad, soyad», «Direktorun adı, soyadı» (printed at the signature on documents), «Ölkə», «Şəhər», «Ünvan», «Telefon», «Email», «Vebsayt».
  - «Bank rekvizitləri»: «IBAN», «Bank», «SWIFT / BIC».
  - «Əlaqə şəxsləri»: add with «Əlavə et».
  - «Etiketlər», «Qeydlər».
- **Rules:**
  - The VÖEN is unique in the company, including deleted records.
  - The IBAN check digits are verified.
  - The type cannot change against existing contracts: use «Müştəri və təchizatçı» instead.
  - A party with open contracts cannot be deleted.
- **Card page:**
  - Buttons «Hərəkətlər», «Üzləşmə aktı», «Müqavilə bağla», «Redaktə».
  - KPIs, contracts, projects, recent bank operations, shipments, and «Fayllar».
- **Quick create:** inside the contract form, the counterparty field has «Yeni kontragent» (modal; «Əlavə et və seç»).
- **Ledger «Hərəkətlər»:** debit, credit and balance per currency for a period («Bu ay», «Keçən ay», «Bu il»). «Excel» exports it.

## 7. «Üzləşmə aktları» (reconciliation acts, /reconciliation, needs CRM view)
- **List:** one row per buyer and project. Filters «Hamısı», «Müştəri borcludur», «Biz borcluyuq», «Bağlanıb». The button «Akt» opens the act.
- A buyer appears once a Commercial Invoice or a no-invoice amount has been billed.
- **Act page:**
  - Set «Layihə», «Başlanğıc» and «Son», then click «Göstər».
  - A summary per currency: invoices initial and final, changes with reasons, paid, refunded, and the result.
  - Payments show which invoice each one closed. A payment closes its own Trade's invoice first, then the oldest open invoice. Any surplus is an advance.
  - Buttons: «Çap / PDF» (browser print, with «İmza, möhür» blocks), «Excel» (needs CRM export), «Kontragent kartı».
- There is no currency selector; each currency is shown separately.

## 8. Contracts, purchasing, warehouse, shipments

### 8.1 «Müqavilələr» (/contracts, needs contracts view)
- **Kinds:** «Satış» (with a customer), «Alış» (with a supplier), «Xidmət alışı» (only with a logistics company).
- **Statuses:** «Layihə», «İmzalanıb», «İcrada», «Bitib», «Ləğv».
- **List:** filters Status (also «Açıq (imzalanmış + icrada)»), «Növ», «Valyuta», «Bitir», dates. Export needs contracts export.
- **Form «Yeni müqavilə»:**
  - «Kontragent» (must exist in CRM; the kind must match the party type) and «Müqavilənin növü».
  - «Nömrə» (auto MQ-YYYY-NNNN), «Müqavilə tarixi», «Status», «Mövzu», «Məbləğ», «Valyuta».
  - The CBAR rate of the contract date and the AZN equivalent are stored. A missing rate blocks saving.
  - «Başlama tarixi», «Bitmə tarixi», «Avtomatik uzadılır», «Ödəniş şərtləri».
  - For service contracts, «Logistika xidmətinin şərtləri»: route, transport, tariff and unit, payment basis, and so on.
  - «Ödəniş qrafiki»: the «Mərhələ» button adds a stage. The schedule total cannot exceed the contract amount.
  - «Məsul şəxs», «Layihə», «Qeydlər».
- **Contract page:**
  - «PDF».
  - «Əlavə razılaşma»: a supplementary agreement with the same party.
  - «Redaktə».
  - Schedule stages are marked «Ödənildi» or «Geri al».
  - Bank operations, with «Əməliyyat» to add one.
  - «Müqaviləni sil»: refused if bank operations are linked; set the status to «Ləğv» instead.
- **Reminders:** before the end date (default 30/7/1 days) and before schedule payments (3/0 days). They go to the responsible person.

### 8.2 «Satınalma» (needs purchasing permissions)
- **«Satınalma sifarişləri»:**
  - «Yeni sifariş»: «Satıcı», «Tarix», «Gözlənilən tarix», «Valyuta», «Anbar», «Sifariş», goods lines. Click «Sifarişi yaz».
  - On the order: «Malı qəbul et», «Sifarişi bağla» or «Yenidən aç», «Ləğv et» (only while open with no receipt).
- **«Alış qəbulları»:**
  - «Yeni qəbul»: «Satıcı», «Qəbul tarixi», «Anbar», «Valyuta», «Satıcının faktura №», lines with «Çəki, kq». Click «Qəbul et və anbara yaz».
  - The receipt posts a warehouse receipt at the CBAR rate.
  - Cancel with «Qəbulu ləğv et».
- **«Maliyyət dağıtımı»** spreads expenses into the goods cost:
  1. Choose expense documents.
  2. Choose receipts.
  3. Choose the method: «Dəyərə görə», «Miqdara görə», «Çəkiyə görə» or «Bərabər».
  4. Click «Böl və mayaya əlavə et».
  - Cancel with «Dağıtımı ləğv et».
- Orders, receipts and allocations cannot be edited, only closed or cancelled.

### 8.3 «Anbar» (needs warehouse permissions)
- **«Anbar qalıqları»:** stock by product and warehouse at any date, average cost in AZN, «Az qalıb», «Yolda (transfer)». «Excel» export.
- **«Anbar sənədləri»:** «Yeni sənəd» offers:
  - «Mədaxil (alış)»
  - «Məxaric (satış / göndəriş)»
  - «Anbarlararası transfer»
  - «Açılış qalığı»
  - «Sayım»
  - «Silinmə»
  - «Sərf (daxili istifadə)»
  - Click «Sənədi yaz».
  - Stock can never go below zero.
  - There is no editing; use «Sənədi ləğv et» with a reason.
- **Shortcuts from other pages:**
  - Receipt from a seller invoice: invoice page → «Anbara qəbul et».
  - Issue for a Trade: Trade page → «Anbardan məxaric».
- **«Məhsullar»:** «Məhsul əlavə et» with «Kod (Product Code)», «Ad», «HS kod», «Ölçü vahidi», «Minimum qalıq», «Aktiv». A product with movements cannot be deleted; deactivate it instead.
- **«Anbarlar»:** «Yeni anbar» with «Kod», «Ad», «Növ», «Ünvan», «Məsul şəxs», «Aktiv».

### 8.4 Logistics shipments (/shipments, needs logistics view; no menu item)
- **Reach it** from the dashboard «Logistika» widget, the «Yoldakı yüklər» KPI, search, the CRM card «Daşıdığı yüklər», or «Gecikən yük» reminders.
- **Page «Logistika əməliyyatları»:** status cards «Planlaşdırılıb», «Yüklənir», «Yolda», «Gömrükdə», «Çatdı», «Təhvil verildi». Buttons «Yeni yük» and «Import».
- **Shipment form:** «İstiqamət», route, dates, «Daşıyıcı», «Nəqliyyat növü», «Konteyner №», «CMR / konosament / AWB», weight, volume, «Layihə», «Müqavilə».
- **Shipment page:**
  - The next-status button.
  - «Xərc əlavə et» (Fraxt, Gömrük, Sığorta, Anbar, Digər, at CBAR).
  - «Status tarixçəsi».
- This is separate from Trade logistics (3.10).

## 9. Money: bank, expenses, founders, currency

### 9.1 «Bank hesabları» (/bank/accounts, needs bank view)
- **Bank page tabs:** «Əməliyyatlar», «Valyuta alış-satışı», «Bank hesabları», «Hesab auditi», and «Çıxarış importu» (needs bank import).
- **The page:** accounts grouped by bank, with the balance and the AZN equivalent at today's CBAR.
- **Add an account:**
  1. Click «Hesab əlavə et».
  2. Fill «Hesabın adı», «Bank», «IBAN», «Valyuta», «Başlanğıc qalıq» and «Qalıq tarixi», and tick «Aktiv».
  3. Click «Yadda saxla».
- **Rules:**
  - The currency cannot change once the account has operations.
  - Deleting an account with operations deactivates it instead.
- **«Çıxarış»:** the account statement for a period, with «Əvvəlki qalıq», «Mədaxil», «Məxaric», «Son qalıq» and a running balance. «Excel» and «PDF» export.

### 9.2 «Bank əməliyyatları» (/bank/transactions)
- **List:** buttons «Mədaxil», «Məxaric», «Köçürmə»; filters «Hesab», «İstiqamət», «Növ», «Kateqoriya», dates. Export needs bank export.
- **Income or expense:**
  1. Click «Mədaxil» or «Məxaric».
  2. Fill «Hesab», «Tarix» (not in the future) and «Məbləğ». The CBAR rate loads automatically.
  3. If the bank used another rate, tick «Bank fərqli məzənnə tapşırıb» and fill «Bankın faktiki məzənnəsi». The «Kurs fərqi» is shown.
  4. Under «Bağlılıqlar», fill «Kontragent», «Müqavilə», «Layihə», «Kateqoriya», «Təyinat» and «Sənəd / ödəniş tapşırığı №».
  5. Click «Qeyd et», or «Qeyd et və yenisini əlavə et».
  - Edit («Redaktə et») can also change «Hesab»: the movement goes to that account, in its currency, at the CBAR rate of the day. A movement made by an expense, a seller or logistics payment or a founder's entry shows a link: its account is changed there.
  - Every account list offers TuranBank first (cards and blocked money after it).
  - The form has no Trade field. Trade payments are entered on the Trade itself (3.9).
- **Transfer or conversion between own accounts:**
  1. Click «Köçürmə».
  2. Fill «Göndərən hesab», «Alan hesab», «Tarix», «Silinən məbləğ», and «Daxil olan məbləğ» if the currencies differ.
  3. Click «Qeyd et».
  - Transfers and conversions cannot be edited: delete them and enter them again. Deleting one side deletes both.
- **Attachments:** files can be attached to an operation («Fayllar»).

### 9.3 «Valyuta alış-satışı» (/bank/exchanges)
- Buying or selling currency between our accounts, with the CBAR rate and the bank's rate side by side.
- **Steps:**
  1. Set «Tarix».
  2. Choose «Əməliyyat»: «Valyuta alışı» or «Valyuta satışı».
  3. Fill the amount and currency, and the counter currency.
  4. Choose «Silinəcək hesab» and «Mədaxil hesabı».
  5. Type «Bankın kursu».
  6. Optionally choose «Layihə (istəyə bağlı)» and «Sifariş (istəyə bağlı)». With a Trade, the panel «Sifarişin valyuta ehtiyacı» appears, and the CBAR difference goes to that Trade's profit.
  7. Click «Əməliyyatı icra et».
- **From a Trade:** the button «Valyuta alış-satışı» beside the Trade's tabs opens the same form in a popup, with the project and the Trade already chosen. It closes only with «Bağla» (✕): a click outside does not close it. After «Əməliyyatı icra et» you stay on the Trade page. Needs bank create.
- Edit with «Redaktə et», or cancel with «Ləğv et» (both bank movements are removed).

### 9.4 «Bank hesabları auditi» (/bank/audits)
- Upload the bank's Excel statement and compare it line by line with the system.
- **Upload:**
  1. Choose «Bank çıxarışı (Excel)».
  2. Leave «Hesab» as «IBAN-a görə avtomatik», or pick the account.
  3. Click «Yüklə və yoxla».
  - Needs bank import.
- **Statuses:** «Uyğun», «Tarix fərqlidir», «Məbləğ fərqlidir», «Sistemdə yoxdur», «Bankda yoxdur», and others.
- **Fixes** (need bank update):
  - «Sistemə əlavə et»: as an expense, as a bank operation, or via the expense form.
  - «Tarixi … et».
  - «Məbləği … et», or «Mənbədə düzəlt →».
  - «Sistemdən sil».
- **Manual match:** tick lines on both sides, then click «Birləşdir». «Ayır» undoes the match.

### 9.5 «Xərclər» (/expenses, needs expenses view)
- **List:** period stats, paid and unpaid, overdue; filters; «Excel» and «PDF».
- **Add an expense:**
  1. Click «Xərc sənədi əlavə et».
  2. Fill «Sənəd növü», «Sənəd №» (auto), and optionally the scan files.
  3. Fill «Sənəd tarixi», «MZ sətri», «Təsvir», «Məbləğ», «Valyuta», «Kimə (kontragent)», «Layihə», and the Trade.
  4. Choose «Ödəniş statusu»:
     - «Ödənilib»: then «Nağd» or «Hesabdan köçürmə», with a date and «Bank hesabı».
     - «Ödənilməyib»: with «Son ödəniş tarixi».
     - «Hesablanıb».
  5. Click «Yadda saxla», or «Saxla və yenisi».
- **Rules:**
  - A paid bank expense creates the bank movement automatically. The account must be in the expense's currency.
  - **Pay an unpaid expense later:** click «Ödə» on the row.
  - An expense included in a cost allocation cannot be edited or deleted.
- **Tab «Xərc kateqoriyaları»:** «Ad», «Rəng», «MZ sətri», «Pul axınında göstərilsin» (on by default). Turned off, the category's expenses stay out of «Cashflow» and the row shows «Pul axınında yoxdur». Use it only for money that came by mistake and went back, and turn off both sides (the receipt's category in «Tənzimləmələr» → «Kateqoriyalar» too), or the cash flow's balance will not match the bank.

### 9.6 «Təsisçi qoyuluşu» (/founders, needs bank view)
- Money a founder puts into or takes out of a company account.
- **Add an entry:**
  1. Click «Yeni yazı».
  2. Choose «Mədaxil» or «Məxaric».
  3. Fill «Tarix», «Təsisçi», «Hesab», «Məbləğ» and «Təsvir».
  4. Click «Əlavə et».
- The entry records a bank movement. The page shows «Təsisçilərə borc (bu gün)».

- «Təyinatı»: «Borc» makes a debt to the founder and appears in «Öhdəliklərim»; «Nizamnamə kapitalı» and «Dividend» do not.

### 9.6a «Şirkətlərarası borc əməliyyatları» (/company-loans, needs bank view)
- A loan from company A to company B, or its return, between the companies the user works in.
- **Add one:**
  1. Choose «Borc verilir» or «Borc qaytarılır».
  2. Choose «Göndərən şirkət» and its «Hesab», then «Alan şirkət» and its «Hesab». Both accounts must be in the same currency. «Yerini dəyiş» swaps them.
  3. Fill «Tarix», «Məbləğ», and if needed «Borc müqaviləsi №» and «Təsvir». Click «Əlavə et».
- One entry books a movement in both companies. It appears in the Cash Flow of both, in «Öhdəliklərim» of both (the borrower under «Ödəməli olduğum», the lender under «Mənə gəlməli ödənişlər») and on line 76 of the balance. It is not income or expense.
- The cards at the top show who owes whom now. Bank create (update, delete) rights are needed in both companies. The movements are changed only here, not in «Bank əməliyyatları».

### 9.7 Currency pages
- **«Valyuta məzənnələri» (/currency):** CBAR rates for any past «Tarix» («Bugün», «Dünən», «1 həftə əvvəl», «1 ay əvvəl»), with the bulletin date, the change, and a chart over «30 gün», «90 gün» or «1 il».
- **«Birja» (/exchanges):** currencies against USD from several central banks and markets. These figures are for information only and are never used in calculations. A company admin can add an Investing.com widget.
- **«CBAR kursları importu»** (/currency/import, needs currency import) is for when CBAR is unreachable:
  - Upload «CBAR bülleteni (XML)».
  - Or use «Excel ilə», with «Şablon».
  - Or «Əl ilə»: «Tarix», «Valyuta», «Məzənnə (AZN)», «Nominal».
  - These rates are platform-wide. They never overwrite CBAR's own rate, and CBAR replaces them when it answers.
- **«Məzənnə fərqi» (/fx-difference):** a calculator of realised and year-end exchange differences for tax purposes. Nothing is saved. Add rows with «Sətir əlavə et», then click «Hesabla».

## 10. Analytics and reports
- **Shared period bar** on the «Hesabatlar» pages: «Ayından», «Ayınadək», then «Göstər», or a quick period («Bu ay», «Keçən ay», «Bu rüb», «Bu il», «Keçən il», «Son 12 ay»). It applies to all reports.
- **Reports with data:**
  - «Təsisçi hesabatı»: income, expenses, profit, margin, taxes («MV 20%», «Dividend 5%»); filter by project and Trade. No export.
  - «Cashflow»: monthly cash flow in AZN, with revaluation. Click a figure to see how it was built. «Excel».
  - «Mənfəət və zərər»: P&L by account line per month. «Excel».
  - «Balans»: assets and liabilities at a month end. «Excel».
  - «Kurs fərqləri»: CBAR against bank rate gains and losses. «Excel».
  - «Layihə hesabatları»: per project and Trade, with forecast and FX toggles. «Excel» and «Proqnoz üzrə Excel».
  - «Yekun hesabat»: one row per seller invoice. Click a column name for «Hesablama qaydası». «Excel».
- **Placeholders:** «Alış hesabatları» and «Xərclər hesabatı» have no data yet. They show «Hesablama qaydaları təsdiqləndikdən sonra aktivləşəcək».
- **«Mənfəətin hesablanması»:** see 3.13. «Excel» per project needs reports export.
- **«Digər hesabatlar» (/reports):**
  - «Gəlir və xərc», «Bank hesabı üzrə hərəkət», «Kontragent dövriyyəsi və akt-üzləşmə», «Müqavilələrin icrası», «Layihə büdcəsi və faktiki xərc», «Logistika xərcləri və gecikmələr», «Kurs fərqi», «İstifadəçi fəaliyyəti».
  - Click «Aç», set the filters, then click «Hesabla».
  - «Excel» and «PDF» need reports export.
- **Permissions:** all reports need reports view. Each report under «Digər hesabatlar» also needs its module's view.

## 11. «Importlar» (/imports)
- **Types**, each with its own import permission:
  - «Müştəri və təchizatçılar»: existing VÖENs are skipped.
  - «Layihələr» and «Tapşırıqlar».
  - «Bank çıxarışı»: choose the «Bank hesabı». Duplicate rows (same date, amount and purpose) are skipped, and the rate comes from CBAR per row date.
  - «Yüklər».
- **Steps:**
  1. Choose the file (.xlsx, .xls or .csv, up to 10 MB, header in the first row). «Nümunə şablonu yüklə» downloads a template.
  2. Click «Davam et».
  3. Check «Sütunların uyğunlaşdırılması» and the preview.
  4. Click «N sətri import et». Only rows without errors are written.
  5. Download the «Xətalar faylı» for the failed rows.
- **History:** «Import tarixçəsi».
- **«Toplu sifariş importu — ATF cədvəli»** (needs projects create and bank create): bulk Trades from the company's ATF workbook.
  1. Upload the file.
  2. Choose the project, the parties and contracts, and the RUB, AZN and EUR accounts.
  3. Click «Yoxla və davam et».
  4. Click «İmportu başlat».
- **Not importable:** expenses and warehouse data cannot be imported.

## 12. Files and history
- Most records (Trades, invoices, contracts, counterparties, bank operations) have a «Fayllar» block: PDF, images, Word, Excel, up to 15 MB.
- They also have a history of changes.
- The full audit is in Settings → «Audit».

## 13. Settings («Tənzimləmələr», /settings)
- **Tabs, by permission:** «Ümumi baxış», «Şirkət», «İstifadəçilər», «Rollar», «İcazələr», «Ümumi», «Təsdiq axını» (only if the approval flow is on), «Mail», «AI», «Kateqoriyalar», «Bank komissiyası», «Girişlər», «Sessiyalar», «Audit», «Mail jurnalı».
- **Permissions:** viewing needs settings view; saving needs settings update. Without update, «Yadda saxla» is disabled.

### 13.1 «Şirkət»
- Fields: «Şirkətin adı», «VÖEN», «Telefon», «Email», «Ünvan», «Direktorun adı, soyadı» (printed as the seller signatory on documents), «Bank rekvizitləri», «Loqo» (PNG, JPG or WEBP, up to 1 MB).
- Click «Yadda saxla».

### 13.2 «Ümumi»
- «Header məzənnə lenti»: the ticker currencies, 1–12.
- «Xatırlatma qaydaları»: days separated by commas, for «Müqavilənin bitməsi» (30, 7, 1), «Müqavilə ödənişləri» (3, 0) and «Tapşırığın son tarixi» (1, 0). An empty field turns that reminder off.
- «Gündəlik xülasənin vaxtı».
- «Nömrələmə şablonları»: «Layihə kodu», «Müqavilə nömrəsi», «Yük nömrəsi». The Trade numbering is not editable here.

### 13.3 «İstifadəçilər»
- **Invite a user:**
  1. Click «İstifadəçi dəvət et».
  2. Fill «Ad, soyad», «Email», «Vəzifə», «Telefon» and «Rol».
  3. Click «Dəvət göndər».
  - The link is valid 7 days. The plan's user limit applies.
- **Row menu:** «Redaktə», «Dəvəti yenidən göndər», «Kilidi aç», «Bütün sessiyaları bağla», «Deaktiv et».
- **Rules:**
  - Users are never deleted, only deactivated.
  - You cannot change your own role or deactivate yourself.
  - One active admin must remain.

### 13.4 «Rollar»
- «Yeni rol»: «Rolun adı» plus the module × action matrix. Any action adds «Baxış».
- The Admin role cannot be edited. System roles cannot be deleted. A role that has users cannot be deleted.

### 13.5 «İcazələr»
- **Tab «Rollar üzrə»:** all roles side by side. One «Yadda saxla» saves them.
- **Tab «İstifadəçi üzrə»:** pick a user, then per action choose «Roldan», «İcazə ver» or «Qadağan et».
  - Denying «Baxış» closes the whole module.
  - Not possible for admins or for yourself.
- **How to give a user access to Bank:**
  - Either change their role in «İstifadəçilər» → «Redaktə» → «Rol» (for example «Mühasib»).
  - Or open «İcazələr» → «İstifadəçi üzrə» → the user → row «Bank əməliyyatları» → «İcazə ver» → «Yadda saxla».
  - Bank must be in the company's plan.

### 13.6 «Mail»
- The company SMTP: «SMTP server», «Port», «İstifadəçi adı», «Şifrələmə», «Şifrə» (stored encrypted; leave it blank to keep the stored one), «Göndərən email», «Göndərən adı».
- «Test mail»: fill «Kimə», then click «Test mail göndər».

### 13.7 «Təsdiq axını» (only when the approval flow is on)
- **Set the approvers:**
  1. Click «Təsdiqləyən əlavə et».
  2. For each step, pick a person and «Vəzifə / addım adı».
  3. Order the steps with «Yuxarı» and «Aşağı».
  4. Click «Yadda saxla».
- Up to 10 steps; the same person cannot appear twice.
- Changes do not affect invoices already in approval.

### 13.8 «AI»
- **Set the key** for the Packing List «AI ilə düzəlt»:
  1. Paste the company's Claude API key (it starts with «sk-ant-») into «API açarı». It is created in the Anthropic console under «API Keys» → «Create Key».
  2. Click «Yadda saxla».
- The key is stored encrypted and never shown again. «Açarı sil» removes it.
- The model is fixed and cannot be chosen. Usage is billed to the company's own Anthropic account.

### 13.9 «Kateqoriyalar»
- Bank operation categories: «Ad», «Rəng», then «Əlavə et».
- Deleting a category leaves its operations without a category.
- «Daxilolma kateqoriyaları» (the categories of money in): the badge «Pul axınında» / «Pul axınında yoxdur» switches whether its receipts show in «Cashflow». Same rule as for expense categories: only for a receipt by mistake and its return, both sides off.

### 13.10 «Bank komissiyası»
- The bank's fee on outgoing payments: «Faiz» of the amount, kept between «Ən az» and «Ən çox».
- **Add a rule:** fill «Bank» (or «Bütün banklar»), «Valyuta», «Bu tarixdən etibarən», «Faiz (%)», «Ən az» and «Ən çox», then click «Əlavə et».
- A rule for the paying account's bank wins over «Bütün banklar».
- The built-in rule is EUR 0.25%, minimum 25, maximum 300.
- The fee can still be edited on each payment.

### 13.11 Logs (need logs view)
- «Girişlər»: login and logout events.
- «Sessiyalar»: «Bağla» logs a device out; needs users update.
- «Audit»: who created, changed or deleted what. «Təfərrüat» shows the diff.
- «Mail jurnalı»: sent mails and their status.

## 14. Not available
As far as the code shows, the system does **not** offer:
- Replying to letters or writing new ones from the mailbox («Poçt qutusu» reads incoming mail; the only letters sent from it are buyer documents via «E-poçtla göndər»). System mail is only sent automatically (reminders, summary, invites).
- A native mobile app (iOS or Android). There is only the installable web app («Yüklə»).
- Live bank connections (online banking or an API). Bank data comes in by manual entry, Excel statement import, or the audit upload.
- Any exchange-rate source other than CBAR for calculations, or the use of another day's rate when a rate is missing. Rates for future dates.
- Self sign-up of new companies. The platform owner creates companies.
- Turning the invoice approval flow on or off from Settings; it is switched on by the platform.
- Choosing the AI model.
- Editing the Trade numbering pattern.
- Editing transfers and conversions (delete and re-enter instead), or editing purchase orders, receipts, cost allocations or warehouse documents (only cancel or close).
- Importing expenses or warehouse documents.
- Data in «Alış hesabatları» and «Xərclər hesabatı» (placeholders).
- Export of «Təsisçi hesabatı», founder entries, currency exchanges or the mail log.
- Hard-deleting users (only deactivation).
- A currency selector in reconciliation acts, or a server-generated PDF of an act (it is printed from the browser).
