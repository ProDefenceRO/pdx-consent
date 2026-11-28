# ProDefence Consent (pdx-consent)

Plugin WordPress gratuit pentru consimțământul la cookie-uri (GDPR, ePrivacy), fără servicii terțe: fără cont, fără scanare în cloud, fără date trimise în afara site-ului. Realizat de [ProDefence](https://www.prodefence.ro).

*Free WordPress cookie-consent plugin (GDPR, ePrivacy) with no third-party services: no account, no cloud scanning, no data leaving your site. Banner texts in Romanian and English; the admin screens are in Romanian for now.*

Pluginul este un instrument, nu o garanție de conformitate: temeiurile, textele și inventarul rămân în răspunderea operatorului.

## Ce face

- Banner RO/EN (Polylang sau limba WordPress), cu „Refuză" și „Acceptă toate" la fel de vizibile și nicio categorie bifată din oficiu.
- Google Consent Mode v2: stare implicită „refuzat" emisă prima în `<head>`, actualizare la alegere.
- Blocarea scripturilor și a cadrelor terțe până la consimțământ, pe bază de șabloane de adresă. Pagina HTML este identică pentru toți vizitatorii, deci merge cu orice cache.
- Jurnal local de consimțăminte (tabelul `{prefix}pdxc_log`): ID aleatoriu, dată UTC, versiunea politicii, alegeri, limbă, amprentă HMAC a adresei IP trunchiate. Căutare după ID și export CSV.
- Retragerea consimțământului: șterge cookie-urile categoriei și reîncarcă pagina.
- Shortcoduri: `[pdx_cookie_table]` (tabelul din politica de cookie-uri) și `[pdx_consent_button]`. Orice link către `#pdx-consent` redeschide preferințele.
- Declarație pentru WP Consent API (Site Kit).
- Auditor local: pe un eșantion de afișări, compară cookie-urile și domeniile externe contactate cu inventarul și cu alegerea vizitatorului. Semnalează în administrare și pe e-mail cookie-urile nedeclarate și terții contactați fără consimțământ. Nu păstrează date despre vizitatori și nu trimite nimic în afara site-ului.
- Jurnal verificabil: fiecare înregistrare poartă amprenta celei dinainte. Butonul „Verifică integritatea" arată exact unde a fost modificat jurnalul; „Manifest de integritate" și punctul de control săptămânal pe e-mail păstrează capătul lanțului în afara site-ului.
- Global Privacy Control: semnalul browserului este tratat ca refuz, fără banner.
- Înregistrare opțională a instalării (fila Înregistrare): la cerere, site-ul trimite către ProDefence adresa lui, versiunea pluginului și, dacă este completată, o adresă de e-mail pentru alerte de securitate. Fără apăsarea butonului nu se trimite nimic; înregistrarea se retrage oricând.
- Fără „dark patterns" prin construcție: nu există setări care să ascundă refuzul sau să prebifeze categorii.

## Instalare

1. Pluginuri > Adaugă > Încarcă `pdx-consent.zip`, apoi Activează.
2. Setări > Consimțământ cookie-uri: adresa politicii pe fiecare limbă, culorile site-ului, inventarul de cookie-uri.
3. Se dezactivează orice alt plugin de consimțământ (Complianz, Cookiebot), altfel apar două bannere.
4. În politica de cookie-uri se pune `[pdx_cookie_table]`.

## Integritatea jurnalului

Pentru amprente care nu pot fi refăcute de cineva care are acces doar la baza de date, se definește în `wp-config.php` o cheie de cel puțin 32 de caractere, înainte de primul consimțământ înregistrat:

    define( 'PDXC_LOG_KEY', 'un-sir-lung-si-aleatoriu-pastrat-si-in-afara-site-ului' );

Schimbarea ulterioară a cheii face ca verificarea să raporteze lanțul ca rupt. Limita metodei: cine are acces și la fișierele site-ului poate reface lanțul; de aceea contează punctul de control trimis pe e-mail.

## Marcare manuală

    <script type="text/plain" data-pdxc-cat="statistics" data-pdxc-src="https://exemplu.ro/x.js"></script>
    <iframe data-pdxc-cat="marketing" data-pdxc-src="https://exemplu.ro/embed"></iframe>

Un script care nu trebuie blocat niciodată primește atributul `data-pdxc-skip`.
În JavaScript: `window.pdxc.has('statistics')` și evenimentul `pdxc:consent` pe `document`.

## Actualizări

Pluginul își verifică versiunea în depozitul public `ProDefenceRO/pdx-consent` și apare la Actualizări în wp-admin, ca orice plugin. Este singura cerere externă pe care o face, de pe server, nu din browserul vizitatorilor. Se oprește cu `define( 'PDXC_GITHUB_REPO', '' );` în `wp-config.php`.

Versiune nouă (pentru întreținători): se schimbă `Version` și `PDXC_VERSION` în `pdx-consent.php`, apoi se publică un Release cu eticheta `vX.Y.Z`. Arhiva `pdx-consent.zip` este construită și atașată automat.

## Site-uri care nu sunt pe WordPress

`assets/boot.js`, `assets/pdx-consent.js` și `assets/pdx-consent.css` nu depind de WordPress. Au nevoie de obiectul `window.pdxcConfig` (vezi `includes/frontend.php`) și de un punct de scriere pentru jurnal (vezi `includes/log.php`).

## Licență

GPL-2.0-or-later. Realizat de ProDefence (https://www.prodefence.ro).
