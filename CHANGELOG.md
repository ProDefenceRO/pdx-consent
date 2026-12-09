# Istoricul versiunilor

## 0.3.2 (09.12.2026)

- Cookie-urile de preferințe, statistică și marketing găsite în browser fără un acord valabil sunt șterse la încărcarea paginii, înainte de afișarea bannerului (până acum se ștergeau abia la alegere).
- Cookie-urile `cmplz_*` rămase de la Complianz sunt șterse la încărcare; lista se extinde cu filtrul `pdxc_legacy_cookies`.
- Auditorul deosebește un cookie rămas și șters („informativă", fără alertă pe e-mail) de un cookie prezent fără consimțământ.

## 0.3.1 (28.11.2026)

- Afișarea paginii pe care vizitatorul își dă acordul este măsurată de Google cu acordul deja acordat (înainte pleca fără cookie-uri).
- La refuz se șterg și cookie-urile de statistică și marketing rămase în browser de la o soluție anterioară de consimțământ.

## 0.3.0 (28.11.2026)

- Înregistrarea opțională a instalării: domeniu și versiune, e-mail la alegere pentru alerte de securitate, retragere oricând. Nimic nu se trimite fără apăsarea butonului.

## 0.2.0 (28.11.2026)

- Auditor local: semnalează cookie-urile nedeclarate și terții contactați fără consimțământ.
- Jurnal verificabil: lanț de amprente, verificare din administrare, manifest de integritate, punct de control săptămânal pe e-mail.
- Global Privacy Control tratat ca refuz.
- Licență GPL-2.0-or-later.

## 0.1.0 (28.11.2026)

- Banner RO/EN, Google Consent Mode v2, blocarea scripturilor și a cadrelor până la consimțământ.
- Jurnal local de consimțăminte, export CSV.
- Tabelul de cookie-uri generat din inventar, retragerea consimțământului.
