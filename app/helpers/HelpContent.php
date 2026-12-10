<?php
/**
 * HelpContent — the Help Center's FAQs, troubleshooting guides and how-to
 * articles, in both languages.
 *
 * Two audiences: residents, and barangay staff (Employees and Admins; items
 * marked 'admin' are for Admins). Every text is a pair [Tagalog, English] and
 * the page shows the one matching the EN | TG switch. Steps are lists so a
 * how-to reads as numbered steps.
 *
 * To add or correct an article, edit the arrays below — nothing else.
 */
class HelpContent
{
    public const SECTIONS = ['faq', 'trouble', 'howto'];

    /** @return array{faq: array, trouble: array, howto: array} for the reader's role */
    public static function forRole(?string $role): array
    {
        $all = self::all();
        if ($role === null || $role === 'client') {
            return $all['resident'];
        }
        $isAdmin = in_array($role, ['admin', 'superadmin'], true);
        $out = [];
        foreach ($all['staff'] as $section => $items) {
            $out[$section] = array_values(array_filter($items, fn($i) => empty($i['admin']) || $isAdmin));
        }
        return $out;
    }

    /** Pick the reader's language from a [Tagalog, English] pair. */
    public static function pick(array|string $pair): string
    {
        if (is_string($pair)) return $pair;
        return Lang::code() === 'en' ? $pair[1] : $pair[0];
    }

    private static function all(): array
    {
        return [

// ══════════════════════════════════════════════════════════════════════
//  RESIDENTS
// ══════════════════════════════════════════════════════════════════════
'resident' => [

'faq' => [
  ['q' => ['Ano ang BARCOM?', 'What is BARCOM?'],
   'a' => ['Ang BARCOM (Barangay Complaint Management System) ay paraan para maghain ng reklamo sa inyong barangay online, subaybayan ito, at makatanggap ng abiso habang inaasikaso ito — hindi na kailangang pumila para lang magtanong ng status.',
           'BARCOM (Barangay Complaint Management System) lets you file a complaint with your barangay online, track it, and get notified while it is being handled — no need to line up just to ask for its status.']],
  ['q' => ['Libre ba ang paggamit ng BARCOM?', 'Is BARCOM free to use?'],
   'a' => ['Oo. Walang bayad ang paggawa ng account, paghahain ng reklamo at pag-download ng inyong complaint form.',
           'Yes. Creating an account, filing a complaint and downloading your complaint form are free.']],
  ['q' => ['Saang barangay ako maaaring magreklamo?', 'Which barangay can I file with?'],
   'a' => ['Piliin ang barangay kung saan nangyari ang problema o kung saan nakatira ang inirereklamo — hindi kailangang ito ang sarili ninyong barangay.',
           'Choose the barangay where the problem happened or where the respondent lives — it does not have to be your own barangay.']],
  ['q' => ['Ano ang ibig sabihin ng bawat status ng aking reklamo?', 'What does each status of my complaint mean?'],
   'a' => ['Pending — bagong isinumite, hinihintay ang unang pagsusuri. Under Review — sinusuri ng staff. Intervention — iniakyat sa Admin ng barangay. Validated — tinanggap at maaari nang dumaan sa proceedings. Scheduling — inaayos ang petsa ng pagdinig. Proceedings / Monitoring — dinidinig o binabantayan ang kaso. Approving — may pasya na at hinihintay ang kumpirmasyon. Archived — tapos na ang kaso (Resolved, Escalated, Dismissed, Invalid, atbp.). Withdrawal — humiling kayong iurong ito.',
           'Pending — newly submitted, awaiting first review. Under Review — staff are checking it. Intervention — raised to the barangay Admin. Validated — accepted and eligible for proceedings. Scheduling — a hearing date is being arranged. Proceedings / Monitoring — the case is being heard or watched. Approving — a decision was reached and awaits confirmation. Archived — the case has ended (Resolved, Escalated, Dismissed, Invalid, etc.). Withdrawal — you asked to withdraw it.']],
  ['q' => ['Ano ang "Case type" ng aking reklamo?', 'What is the "Case type" of my complaint?'],
   'a' => ['Ito ang uri ng kaso sa loob ng departamento — halimbawa, Theft o Noise Disturbance sa ilalim ng Barangay Tanod. Awtomatiko itong itinatakda mula sa inyong salaysay at maaaring itama ng staff bago ma-validate ang reklamo.',
           'It is the kind of case within the department — for example, Theft or Noise Disturbance under Barangay Tanod. It is set automatically from your narration and staff may correct it before the complaint is validated.']],
  ['q' => ['Maaari ba akong magreklamo nang hindi nagpapakilala?', 'Can I file anonymously?'],
   'a' => ['Oo. Lagyan ng tsek ang "File anonymously" sa form. Hindi makikita ng inirereklamo ang inyong pangalan, pero alam pa rin ng barangay staff kung sino kayo para makausap kayo kung kailangan.',
           'Yes. Tick "File anonymously" on the form. The respondent will not see your name, but barangay staff still know who you are so they can reach you if needed.']],
  ['q' => ['Ano ang Pending Complaint Form at Validated Complaint Form?', 'What are the Pending and Validated Complaint Forms?'],
   'a' => ['Pagkatapos magsumite, maaari ninyong i-download o i-print ang PENDING Complaint Form, pirmahan, at dalhin sa Barangay Hall. Kapag nasuri at inaprubahan ng staff, magiging available ang VALIDATED Complaint Form — ito ang opisyal na kopya.',
           'After submitting you can download or print the PENDING Complaint Form, sign it and bring it to the Barangay Hall. Once staff check and approve it, the VALIDATED Complaint Form becomes available — that is the official copy.']],
  ['q' => ['Sino ang makakakita ng aking reklamo?', 'Who can see my complaint?'],
   'a' => ['Ang barangay staff lamang na humahawak sa departamento ng inyong reklamo. Ang mga kasong VAWC ay kompidensyal at ang itinalagang desk lamang ang makakabasa. Walang pangalan o address sa pampublikong Analytics.',
           'Only the barangay staff who handle your complaint\'s department. VAWC cases are confidential and only the assigned desk can read them. Public Analytics never shows names or addresses.']],
  ['q' => ['Maaari ko bang iurong ang aking reklamo?', 'Can I withdraw my complaint?'],
   'a' => ['Oo, habang hindi pa tapos ang kaso. Buksan ang reklamo, piliin ang Withdraw at isulat ang dahilan. Susuriin ito ng barangay bago tuluyang isara.',
           'Yes, while the case is not yet finished. Open the complaint, choose Withdraw and write your reason. The barangay reviews it before closing the case.']],
  ['q' => ['Bakit kailangan kong i-verify ang aking ID?', 'Why do I need to verify my ID?'],
   'a' => ['Para matiyak ng barangay na totoong residente ang naghahain. Isang beses lang ito — i-upload ang malinaw na larawan ng valid ID sa Settings → ID Verification.',
           'So the barangay can confirm a real resident is filing. It is done once — upload a clear photo of a valid ID in Settings → ID Verification.']],
  ['q' => ['Puwede ko bang gamitin ang BARCOM sa cellphone?', 'Can I use BARCOM on my phone?'],
   'a' => ['Oo. Gumagana ito sa anumang browser, at maaari rin itong i-install bilang app (PWA) — piliin ang "Install" o "Add to Home Screen" sa inyong browser.',
           'Yes. It works in any browser, and it can also be installed as an app (PWA) — choose "Install" or "Add to Home Screen" in your browser.']],
],

'trouble' => [
  ['q' => ['Hindi ko natanggap ang verification o reset code', 'I did not receive my verification or reset code'],
   'a' => [['Tingnan ang Spam / Promotions folder ng inyong email.', 'Hintayin ang 1–2 minuto; minsan naaantala ang email.', 'Tiyaking tama ang spelling ng email na inilagay.', 'Pindutin ang "Resend code". Isang code lang ang gumagana — ang pinakabago.', 'Kung wala pa rin, makipag-ugnayan sa inyong barangay hall.'],
           ['Check the Spam / Promotions folder of your email.', 'Wait 1–2 minutes; emails are sometimes delayed.', 'Make sure the email you typed is spelled correctly.', 'Press "Resend code". Only the newest code works.', 'If it still does not arrive, contact your barangay hall.']]],
  ['q' => ['Nakalimutan ko ang aking password', 'I forgot my password'],
   'a' => [['Sa Log in page, pindutin ang "Forgot password?".', 'Ilagay ang email ng inyong account at pindutin ang Send code.', 'Ilagay ang 6-digit code mula sa email; lalabas ang berdeng tsek kapag tama.', 'Gumawa ng bagong password (9+ karakter, may letra, numero at simbolo) at i-save.'],
           ['On the Log in page, press "Forgot password?".', 'Enter your account email and press Send code.', 'Enter the 6-digit code from the email; a green check appears when it is correct.', 'Create a new password (9+ characters with a letter, number and symbol) and save it.']]],
  ['q' => ['Sinasabing "Hindi nakarehistro" ang aking email', 'It says my email is "not registered"'],
   'a' => [['Suriin ang spelling (hal. gmail.com, hindi gmial.com).', 'Baka ibang email ang ginamit ninyo sa pag-sign up — subukan ang iba pa ninyong email.', 'Kung wala talaga kayong account, pindutin ang Sign Up para gumawa.'],
           ['Check the spelling (e.g. gmail.com, not gmial.com).', 'You may have signed up with another email — try your other addresses.', 'If you really have no account, press Sign Up to create one.']]],
  ['q' => ['Ayaw tanggapin ang aking contact number', 'My contact number is not accepted'],
   'a' => [['Gumamit ng 11 digit na nagsisimula sa 09 (hal. 09171234567).', 'Huwag maglagay ng +63, espasyo o gitling.', 'Kung naitala na ang numero, hindi na ito maidadagdag muli.'],
           ['Use 11 digits starting with 09 (e.g. 09171234567).', 'Do not type +63, spaces or dashes.', 'A number that is already recorded cannot be added again.']]],
  ['q' => ['Hindi ma-upload ang aking larawan o file', 'My photo or file will not upload'],
   'a' => [['JPG, PNG o PDF lamang ang tinatanggap para sa ebidensya.', 'Hanggang 8 MB bawat file — bawasan ang laki o kumuha ng bagong larawan sa mas mababang resolution.', 'Kung gagamit ng camera, payagan ang browser na gamitin ito kapag tinanong.'],
           ['Only JPG, PNG or PDF are accepted as evidence.', 'Up to 8 MB per file — reduce its size or retake the photo at a lower resolution.', 'When using the camera, allow the browser to use it when asked.']]],
  ['q' => ['Nag-log out ako nang kusa / "Nag-expire ang session"', 'I was logged out / "Session expired"'],
   'a' => [['Para sa inyong seguridad, nagla-log out ang BARCOM pagkatapos ng matagal na walang galaw.', 'Mag-log in muli. Kung may sinusulat kayong reklamo, nai-save ang draft sa form kapag bumalik kayo.', 'I-refresh ang page (Ctrl+F5) kung may lumabas na error pagkatapos.'],
           ['For your security, BARCOM logs you out after a long time without activity.', 'Log in again. If you were writing a complaint, the form keeps its draft when you return.', 'Refresh the page (Ctrl+F5) if an error appears afterwards.']]],
  ['q' => ['Hindi ma-download ang complaint form', 'I cannot download the complaint form'],
   'a' => [['Pindutin ang "Download PDF / Print" at piliin ang "Save as PDF" bilang printer.', 'Kung "Invalidated" ang form, hindi na ito mada-download — basahin ang dahilan sa inyong reklamo.', 'Sa cellphone, gamitin ang Share → Print ng inyong browser.'],
           ['Press "Download PDF / Print" and choose "Save as PDF" as the printer.', 'If the form was "Invalidated" it can no longer be downloaded — read the reason on your complaint.', 'On a phone, use your browser\'s Share → Print.']]],
  ['q' => ['Mali ang wika o mukhang luma ang page', 'The language is wrong or the page looks outdated'],
   'a' => [['Pindutin ang EN | TG sa itaas para palitan ang wika; susundan kayo nito sa anumang device.', 'Pindutin ang Ctrl+F5 (o hilahin pababa sa cellphone) para makuha ang pinakabagong bersyon.'],
           ['Press EN | TG at the top to switch language; it follows you on any device.', 'Press Ctrl+F5 (or pull down on a phone) to load the newest version.']]],
],

'howto' => [
  ['q' => ['Paano gumawa ng account', 'How to create an account'],
   'a' => [['Pindutin ang Sign Up sa Log in page.', 'Punan ang pangalan, email, barangay at password.', 'Ilagay ang 6-digit code na ipinadala sa inyong email para ma-verify ito.', 'Mag-log in, at i-upload ang inyong valid ID sa Settings → ID Verification.'],
           ['Press Sign Up on the Log in page.', 'Fill in your name, email, barangay and password.', 'Enter the 6-digit code sent to your email to verify it.', 'Log in, then upload your valid ID in Settings → ID Verification.']]],
  ['q' => ['Paano maghain ng reklamo', 'How to file a complaint'],
   'a' => [['Pindutin ang "File a Complaint".', 'Isalaysay ang nangyari sa sarili ninyong salita — makikita ninyo agad ang departamento at case type.', 'Piliin ang barangay, petsa, oras at lugar ng insidente, at ilagay ang taong sangkot kung kilala.', 'Maglakip ng ebidensya (opsyonal) — larawan o PDF, o kumuha gamit ang camera.', 'Suriin ang lahat sa huling hakbang at pindutin ang Submit Complaint.'],
           ['Press "File a Complaint".', 'Describe what happened in your own words — the department and case type appear right away.', 'Choose the barangay, the date, time and place of the incident, and add the person involved if known.', 'Attach evidence (optional) — a photo or PDF, or take one with the camera.', 'Review everything in the last step and press Submit Complaint.']]],
  ['q' => ['Paano subaybayan ang aking reklamo', 'How to track my complaint'],
   'a' => [['Buksan ang "Track your Complaints".', 'Pindutin ang reklamo para makita ang status, case type at Activity Timeline.', 'Basahin ang "Note from barangay" para sa mga update o hinihingi sa inyo.', 'Tingnan din ang Notifications (kampana) para sa bawat pagbabago.'],
           ['Open "Track your Complaints".', 'Click the complaint to see its status, case type and Activity Timeline.', 'Read the "Note from barangay" for updates or anything asked of you.', 'Also check Notifications (the bell) for every change.']]],
  ['q' => ['Paano sumagot kapag "Kailangan ng inyong tugon"', 'How to reply when "Your reply is needed"'],
   'a' => [['Buksan ang reklamong may markang "Kailangan ng inyong tugon".', 'Basahin ang hinihingi ng barangay.', 'Isulat ang inyong sagot at maglakip ng file kung hinihingi, saka ipadala.'],
           ['Open the complaint marked "Your reply is needed".', 'Read what the barangay is asking.', 'Write your reply and attach a file if asked, then send it.']]],
  ['q' => ['Paano mag-download at magsumite ng complaint form', 'How to download and submit the complaint form'],
   'a' => [['Buksan ang inyong reklamo at pindutin ang Download ng Pending Complaint Form.', 'I-print, pirmahan, at dalhin sa Barangay Hall.', 'Kapag na-validate na ng staff, i-download ang Validated Complaint Form para sa inyong talaan.'],
           ['Open your complaint and press Download on the Pending Complaint Form.', 'Print it, sign it, and bring it to the Barangay Hall.', 'Once staff validate it, download the Validated Complaint Form for your records.']]],
  ['q' => ['Paano humiling ng ibang petsa ng pagdinig', 'How to request a different hearing date'],
   'a' => [['Buksan ang Appointments at piliin ang appointment.', 'Pindutin ang "Humiling ng ibang petsa" at isulat ang dahilan.', 'Mananatili ang kasalukuyang petsa hangga\'t hindi nagpapasya ang barangay — hintayin ang abiso.'],
           ['Open Appointments and choose the appointment.', 'Press "Request another date" and write your reason.', 'The current date stays until the barangay decides — wait for the notification.']]],
  ['q' => ['Paano palitan ang email ng aking account', 'How to change my account email'],
   'a' => [['Pumunta sa Settings → Email ng account → Change email.', 'Ilagay ang kasalukuyang email, ang bagong email, at ulitin ang bagong email.', 'Ilagay ang 6-digit code na ipinadala sa BAGONG email.', 'Tapos na — gamitin ang bagong email sa susunod na pag-log in. Makakatanggap ng abiso ang lumang email.'],
           ['Go to Settings → Account email → Change email.', 'Enter your current email, the new email, and repeat the new email.', 'Enter the 6-digit code sent to the NEW email.', 'Done — use the new email the next time you log in. Your old email receives a notice.']]],
  ['q' => ['Paano mag-log out', 'How to log out'],
   'a' => [['Buksan ang Settings.', 'Mag-scroll pababa at pindutin ang Log Out.'],
           ['Open Settings.', 'Scroll down and press Log Out.']]],
],
],

// ══════════════════════════════════════════════════════════════════════
//  BARANGAY STAFF (Employees & Admins)
// ══════════════════════════════════════════════════════════════════════
'staff' => [

'faq' => [
  ['q' => ['Bakit hindi ko makita ang ilang kaso?', 'Why can\'t I see some cases?'],
   'a' => ['Ang makikita ninyo ay ayon sa mga desk (kategorya) na itinalaga sa inyo — tingnan sa Settings → "Mga desk na bukas sa inyo". Ang kompidensyal na kategorya (hal. VAWC) ay mababasa lamang ng may hawak nito. Ang Superadmin ang nagtatakda ng desk.',
           'What you see depends on the desks (categories) assigned to you — check Settings → "Desks open to you". Confidential categories (e.g. VAWC) are readable only by staff who hold them. The Superadmin sets desks.']],
  ['q' => ['Ano ang pagkakaiba ng Category, Department at Case type?', 'What is the difference between Category, Department and Case type?'],
   'a' => ['Ang Category ang desk na humahawak (hal. Peace and Order / Barangay Tanod), ang Department ang tanggapan nito (Barangay Tanod), at ang Case type ang uri ng kaso sa loob nito (hal. Theft). Ginagamit ang case type sa Analytics at Reports.',
           'The Category is the desk handling it (e.g. Peace and Order / Barangay Tanod), the Department is its office (Barangay Tanod), and the Case type is the kind of case within it (e.g. Theft). Case types are counted in Analytics and Reports.']],
  ['q' => ['Kailan maaaring baguhin ang category o case type?', 'When can the category or case type be changed?'],
   'a' => ['Bago ma-validate ang kaso: sa AI Case Assessment (Department at Case type), o sa Re-categorize. Kapag na-approve na ang form, kailangang i-Reopen muna ito bago baguhin.',
           'Before the case is validated: in the AI Case Assessment (Department and Case type), or with Re-categorize. Once the form is approved, Reopen it first to change it.']],
  ['q' => ['Nagdedesisyon ba ang AI?', 'Does the AI make decisions?'],
   'a' => ['Hindi. Nagmumungkahi lamang ang AI ng kategorya at draft ng complaint form. Ang staff ang nagbe-verify at nag-a-approve. Ang mga kasong VAWC ay hindi kailanman ipinapadala sa AI.',
           'No. The AI only suggests a category and drafts the complaint form. Staff verify and approve. VAWC cases are never sent to the AI.']],
  ['q' => ['Ano ang mangyayari kapag Validate o Invalidate ang pinili ko sa Approve?', 'What happens when I choose Validate or Invalidate under Approve?'],
   'a' => ['Validate — naaaprubahan ang complaint form (Validated Complaint Form) at lilipat ang kaso sa Validated. Invalidate — kailangan ng dahilan; mamarkahang Invalidated ang form at lilipat ang kaso sa Archived · Invalid. Makikita ng residente ang dahilan.',
           'Validate — the complaint form is approved (Validated Complaint Form) and the case moves to Validated. Invalidate — a reason is required; the form is marked Invalidated and the case moves to Archived · Invalid. The resident sees the reason.']],
  ['q' => ['Ano ang mga generated form?', 'What are the generated forms?'],
   'a' => ['Ang Proceeding Sheet, Monitoring Sheet, Escalation Form at Resolution Form ay awtomatikong nabubuo mula sa mga aksyon sa kaso. Draft muna ang mga ito; kapag in-approve ninyo, maaari nang i-download bilang opisyal.',
           'The Proceeding Sheet, Monitoring Sheet, Escalation Form and Resolution Form are generated from the actions on a case. They start as drafts; once you approve them they can be downloaded as official.']],
  ['q' => ['Ano ang Intervention o "Raise"?', 'What is Intervention or "Raise"?'],
   'a' => ['Ginagamit ang Raise kapag may desisyong hindi kayang gawin ng staff nang mag-isa. Lilipat ang kaso sa Intervention at ang Admin ang magpapasya.',
           'Raise is used when a decision is beyond what staff can make alone. The case moves to Intervention and the Admin decides.']],
  ['q' => ['Bakit "<5" ang ilang bilang sa Analytics?', 'Why do some Analytics figures show "<5"?'],
   'a' => ['Itinatago ang maliliit na bilang sa mga pampublikong breakdown para hindi makilala ang isang tao. Buo ang bilang sa mga ulat ng staff.',
           'Small counts are hidden in public breakdowns so no single person can be identified. Staff reports show the exact counts.']],
  ['q' => ['Sino ang nag-a-approve ng ID ng residente at ng mga bagong kawani?', 'Who approves resident IDs and new staff?'],
   'a' => ['Ang Admin at Superadmin. Makikita ang mga naghihintay na ID sa Citizens, at ang mga kawani sa Employees.',
           'The Admin and Superadmin. Waiting IDs are under Citizens, and staff under Employees.'],
   'admin' => true],
  ['q' => ['Ano ang Archive sweep?', 'What is the Archive sweep?'],
   'a' => ['Awtomatikong inililipat sa Archived ang mga kasong matagal nang walang galaw ayon sa itinakdang bilang ng araw. Walang binubura — nananatili ang lahat ng talaan.',
           'Cases with no activity for the set number of days are moved to Archived automatically. Nothing is deleted — every record is kept.'],
   'admin' => true],
],

'trouble' => [
  ['q' => ['"Wala kayong access sa kasong ito"', '"You don\'t have access to this case"'],
   'a' => [['Hindi kasama sa inyong desk ang kategorya ng kaso, o kompidensyal ito.', 'Kung kailangan ninyong tumulong, hilingin sa may hawak na idagdag ang inyong departamento bilang Collaborating department.', 'Kung mali ang desk na nakatalaga sa inyo, makipag-ugnayan sa Superadmin.'],
           ['The case\'s category is not one of your desks, or it is confidential.', 'If you need to help, ask the handling staff to add your department as a Collaborating department.', 'If your assigned desks are wrong, contact the Superadmin.']]],
  ['q' => ['Hindi lumalabas ang aksyong kailangan ko sa Action Panel', 'The action I need is not in the Action Panel'],
   'a' => [['Ang mga aksyon ay ayon sa yugto (stage) ng kaso at sa inyong tungkulin.', 'Ang ilang aksyon ay para lamang sa Admin (hal. pag-apruba sa Approving).', 'I-refresh ang page — baka nailipat na ng ibang staff ang kaso.'],
           ['Actions depend on the case\'s stage and your role.', 'Some actions are for the Admin only (e.g. approving in Approving).', 'Refresh the page — another staff member may have already moved the case.']]],
  ['q' => ['"This form has already been decided"', '"This form has already been decided"'],
   'a' => [['Na-approve o na-invalidate na ang complaint form.', 'Pindutin ang "Reopen for correction" sa AI Case Assessment para maibalik ito sa draft.', 'Gawin ang pagbabago at i-approve muli.'],
           ['The complaint form was already approved or invalidated.', 'Press "Reopen for correction" in the AI Case Assessment to put it back in draft.', 'Make your changes and approve it again.']]],
  ['q' => ['Hindi sumasagot ang AI / "AI is off"', 'The AI does not answer / "AI is off"'],
   'a' => [['Gagawa pa rin ng draft ang sistema mula sa detalye ng kaso — maaari itong i-edit nang mano-mano.', 'Pindutin muli ang "Patakbuhin muli ang AI" makalipas ang ilang minuto.', 'Kung laging naka-off, ipasuri sa Superadmin ang AI settings sa Configurations.'],
           ['The system still prepares a draft from the case details — you can edit it by hand.', 'Press "Re-run AI" after a few minutes.', 'If it is always off, ask the Superadmin to check the AI settings in Configurations.']]],
  ['q' => ['Nawala ang kaso sa aking listahan matapos i-save', 'The case left my list after saving'],
   'a' => [['Nailipat ang kaso sa departamentong hindi ninyo hawak, kaya wala na ito sa inyong listahan.', 'Ang Admin ay makikita pa rin ito; humingi ng tulong kung mali ang paglipat.'],
           ['The case was moved to a department you do not handle, so it left your list.', 'The Admin can still see it; ask for help if the move was a mistake.']]],
  ['q' => ['Hindi ma-print nang maayos ang form', 'The form does not print properly'],
   'a' => [['Gamitin ang "Download PDF / Print" at itakda ang paper size sa A4, margins sa None/Default.', 'Alisin ang tsek sa "Headers and footers" ng browser.', 'Gamitin ang Chrome o Edge para sa pinakamagandang resulta.'],
           ['Use "Download PDF / Print" and set the paper size to A4, margins to None/Default.', 'Untick the browser\'s "Headers and footers".', 'Use Chrome or Edge for the best result.']]],
  ['q' => ['Hindi natatanggap ng residente ang email', 'A resident does not receive emails'],
   'a' => [['Ipasuri sa residente ang spam folder.', 'Tiyaking tama ang email sa kanyang account.', 'Tingnan ng Superadmin ang Email settings at ang mail log sa Configurations; gamitin ang "Send test".'],
           ['Ask the resident to check their spam folder.', 'Make sure the email on their account is correct.', 'The Superadmin can check the Email settings and mail log in Configurations; use "Send test".']]],
  ['q' => ['Walang laman ang Analytics o Reports', 'Analytics or Reports are empty'],
   'a' => [['Palitan ang Period filter (hal. Annually) o ang Custom na petsa.', 'Alisin ang Category o Record type filter.', 'Tandaan: ayon sa petsa ng paghain binibilang ang mga kaso.'],
           ['Change the Period filter (e.g. Annually) or the Custom dates.', 'Clear the Category or Record type filter.', 'Remember: cases are counted by their filing date.']]],
],

'howto' => [
  ['q' => ['Paano suriin ang bagong reklamo (Pending)', 'How to review a new complaint (Pending)'],
   'a' => [['Buksan ang Cases → Pending at pindutin ang kaso.', 'Basahin ang salaysay at ebidensya; tingnan ang Auto-categorization (Department at Case type).', 'Sa AI Case Assessment, itama ang Department, Case type, Severity at mga detalye ng form; pindutin ang Save draft.', 'Pindutin ang Approve → piliin ang Validate o Invalidate (may dahilan).'],
           ['Open Cases → Pending and click the case.', 'Read the narration and evidence; check the Auto-categorization (Department and Case type).', 'In the AI Case Assessment, correct the Department, Case type, Severity and form details; press Save draft.', 'Press Approve → choose Validate, or Invalidate (with a reason).']]],
  ['q' => ['Paano baguhin ang Case type bago ang Validation', 'How to reclassify the Case type before Validation'],
   'a' => [['Buksan ang kaso at mag-scroll sa AI Case Assessment.', 'Piliin ang Department; nasa ilalim nito ang Case type.', 'Pumili ng case type mula sa listahan ng departamentong iyon (o isulat kung wala sa listahan).', 'Pindutin ang Save draft. Kapag na-approve na, i-Reopen muna bago baguhin.'],
           ['Open the case and scroll to the AI Case Assessment.', 'Choose the Department; the Case type is right below it.', 'Pick a case type from that department\'s list (or type one if it is not listed).', 'Press Save draft. Once approved, Reopen the form first to change it.']]],
  ['q' => ['Paano mag-Re-categorize ng kaso', 'How to re-categorize a case'],
   'a' => [['Sa kaso, gamitin ang aksyong may pagpili ng kategorya (hal. Validate o Raise) o ang Re-categorize.', 'Piliin ang tamang kategorya at isulat ang dahilan.', 'Awtomatikong susunod ang Case type sa bagong kategorya; suriin ito sa AI Case Assessment.'],
           ['On the case, use an action with a category choice (e.g. Validate or Raise) or Re-categorize.', 'Choose the right category and write the reason.', 'The Case type follows the new category automatically; check it in the AI Case Assessment.']]],
  ['q' => ['Paano magtala ng insidente (IDL)', 'How to log an incident (IDL)'],
   'a' => [['Pindutin ang "Log an Incident".', 'Isulat ang salaysay; lalabas ang kategorya, departamento at case type — pindutin ang Confirm o Re-categorize.', 'Punan ang petsa, oras, lugar at mga responder, at maglakip ng larawan kung mayroon.', 'I-save; lalabas ang insidente sa Incidents tab ng Cases.'],
           ['Press "Log an Incident".', 'Write the narrative; the category, department and case type appear — press Confirm or Re-categorize.', 'Fill in the date, time, place and responders, and attach photos if any.', 'Save; the incident appears in the Incidents tab of Cases.']]],
  ['q' => ['Paano mag-iskedyul ng pagdinig', 'How to schedule a hearing'],
   'a' => [['Buksan ang Validated na kaso at piliin ang Proceed sa Action Panel.', 'Punan ang Proceeding Sheet (uri, petsa, oras at lugar).', 'Maaabisuhan ang mga partido; makikita ang appointment sa Appointments.'],
           ['Open the Validated case and choose Proceed in the Action Panel.', 'Fill in the Proceeding Sheet (type, date, time and place).', 'The parties are notified; the appointment appears in Appointments.']]],
  ['q' => ['Paano i-approve at i-download ang generated form', 'How to approve and download a generated form'],
   'a' => [['Sa kaso, mag-scroll sa Generated forms.', 'Buksan ang form, suriin, at pindutin ang Approve.', 'Pindutin ang Download PDF / Print para sa opisyal na kopya.'],
           ['On the case, scroll to Generated forms.', 'Open the form, review it, and press Approve.', 'Press Download PDF / Print for the official copy.']]],
  ['q' => ['Paano magdagdag ng Collaborating department', 'How to add a Collaborating department'],
   'a' => [['Sa kaso, hanapin ang Collaborating departments.', 'Piliin ang departamento at isulat ang note kung bakit.', 'Makakakilos na sa kaso ang staff ng departamentong iyon; mananatili ang sariling kategorya ng kaso.'],
           ['On the case, find Collaborating departments.', 'Choose the department and write a note why.', 'Staff of that department can now act on the case; the case keeps its own category.']]],
  ['q' => ['Paano gumawa ng ulat (Reports)', 'How to generate a report (Reports)'],
   'a' => [['Buksan ang Reports.', 'Piliin ang Period (Daily hanggang Annually o Custom), Record type at Category.', 'Pindutin ang Generate; kasama na ang "Case types per category".', 'I-print o i-save bilang PDF.'],
           ['Open Reports.', 'Choose the Period (Daily to Annually or Custom), Record type and Category.', 'Press Generate; it includes "Case types per category".', 'Print it or save it as PDF.']],
   'admin' => true],
  ['q' => ['Paano mag-verify ng ID ng residente', 'How to verify a resident\'s ID'],
   'a' => [['Buksan ang Citizens at hanapin ang residenteng may naghihintay na ID.', 'Tingnan ang ID at ihambing sa pangalan at kaarawan.', 'Pindutin ang Approve o Reject (may dahilan).'],
           ['Open Citizens and find the resident with a waiting ID.', 'View the ID and compare it with the name and birthdate.', 'Press Approve or Reject (with a reason).']],
   'admin' => true],
  ['q' => ['Paano palitan ang email at mag-log out', 'How to change your email and log out'],
   'a' => [['Buksan ang Settings → Email ng account → Change email.', 'Ilagay ang kasalukuyang email, ang bago, at ulitin ito; ilagay ang code na ipinadala sa bagong email.', 'Para mag-log out, pindutin ang Log Out sa ibaba ng Settings.'],
           ['Open Settings → Account email → Change email.', 'Enter your current email, the new one, and repeat it; enter the code sent to the new email.', 'To log out, press Log Out at the bottom of Settings.']]],
],
],
        ];
    }
}
