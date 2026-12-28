# Administrare

## Căutare

| Scrii | Găsește |
|---|---|
| `factura enel` | ambele cuvinte, oriunde, inclusiv „facturi”, „facturilor”; diacriticele nu contează |
| `"act adițional"` | exact expresia |
| `factura -storno` | fără cele care conțin „storno” |
| `125/2026` | numărul de înregistrare |

Se caută în număr, nr. extern, obiect, descriere, cuvinte cheie, corespondent, CUI, AWB, dosar și în textul fișierelor (PDF, Office, imagini și scanări prin OCR). Fișierele devin căutabile după rularea worker-ului, de regulă în 1-2 minute. OCR: primele 30 de pagini.

## Cine vede un document

1. Întotdeauna: cine l-a înregistrat, responsabilul actual, cei puși „pentru informare”.
2. Altfel, după rol: toate documentele sau doar cele ale departamentului.
3. Documentele **confidențiale** cer în plus dreptul „Vede documentele confidențiale”.
4. Registrele **restricționate** sunt vizibile doar persoanelor alese, indiferent de rol.

Un administrator își poate acorda acces la un registru restricționat; operațiunea rămâne în audit.

## Reguli fixe

- Înregistrările nu se șterg, se anulează cu motiv. Numărul, data și registrul nu se pot schimba. Regula este impusă de trigger-e în baza de date.
- După „Închide anul” nu se mai adaugă, modifică sau anulează înregistrări. Repartizarea și finalizarea rămân posibile.
- Un fișier șters din document rămâne pe disc și în istoric. Ștergerea definitivă se face doar din „Termene de păstrare”, după expirare, cu numărul procesului-verbal.

## Consolă

```bash
cd /opt/registratura
runuser -u www-data -- php bin/console.php reset-password UTILIZATOR   # și 2FA
runuser -u www-data -- php bin/console.php verify-audit                # cod de ieșire 2 = jurnal alterat
runuser -u www-data -- php bin/console.php verify-files                # recalculează SHA-256
runuser -u www-data -- php bin/console.php reindex
runuser -u www-data -- php bin/console.php test-mail adresa@firma.ro
```

`verify-audit` și `verify-files` pot fi rulate periodic din Wazuh (command monitoring).

## E-mail și antivirus

În `/opt/registratura/config/config.php`: secțiunea `smtp` (certificatul serverului de mail trebuie să fie valid pentru numele din `host`) și `'clamav' => true`, după `apt install clamav-daemon`. Cu antivirusul activ, un fișier care nu poate fi scanat este respins.

## Backup și restaurare

Zilnic la 01:30, în `/var/backups/registratura`, 30 de zile. **Este pe același server: copiază-l și în altă parte.** Arhiva conține date personale și `config.php` cu secretele aplicației, deci criptează copia externă. Fără `app_key` din `config.php` auditul nu mai poate fi verificat, iar 2FA trebuie resetat.

```bash
B=/var/backups/registratura/AAAALLZZ-HHMMSS
(cd $B && sha256sum -c SHA256SUMS)
mariadb -e "DROP DATABASE IF EXISTS registratura; CREATE DATABASE registratura CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
zcat $B/db.sql.gz | mariadb registratura
tar -C /opt/registratura -xpf $B/files.tar
```

Pe un server nou rulează întâi `install.sh`, apoi pașii de mai sus. `config.php` restaurat are altă parolă de bază de date decât cea nou generată; aliniaz-o:

```bash
P=$(php -r '$c=require "/opt/registratura/config/config.php"; echo $c["db"]["pass"];')
mariadb -e "ALTER USER registratura@localhost IDENTIFIED BY '$P'"
```

## Contracte

Fiecare contract are un dosar: datele lui (partener, numere, obiect, termene, valoare, facturare, garanții), câmpurile adăugate de administrator în **Contracte › Câmpuri**, fișierele proprii (contractul scanat, acte adiționale, anexe, garanții) și documentele din registratură legate de el (facturi, corespondență, acte adiționale înregistrate).

- **Acces**: „Vede toate contractele” și „Adaugă și modifică contracte”, din **Roluri și drepturi**. Fără aceste drepturi, fiecare vede doar contractele la care este responsabil. Documentele din registratură legate de un contract rămân vizibile doar celor care au acces la ele.
- **Avertizări**: responsabilul primește notificare (și e-mail, dacă este configurat) cu numărul de zile ales la contract înainte de expirare; la contractele cu prelungire automată, înainte de termenul de denunțare. Valoarea propusă la contractele noi se schimbă din **Setări** (implicit 30 de zile).
- **Prelungire automată**: după data expirării, contractul se prelungește singur cu perioada aleasă, iar schimbarea apare în istoric.
- Contractele încetate sau reziliate rămân în evidență, dar nu mai primesc avertizări.

## Actualizare

Manual: preia versiunea nouă (`git fetch --tags && git checkout vAAAA.LL.ZZ.NN`) și rulează din nou `install.sh --domain ...`. Datele, `config.php` și configurația nginx se păstrează, iar migrările din `sql/migrations` se aplică automat.

Automat, la fiecare versiune publicată: `docs/publicare.md`.

## Limite

- Auditul semnat detectează modificările făcute direct în bază. Cine are root pe server are și cheia, deci pentru probă independentă trimite copiile pe un sistem separat.
- Ora înregistrării este ora serverului; menține NTP activ. Nu este marcă temporală calificată.
- Fișierele nu sunt criptate de aplicație; folosește criptarea discului sau a stocării.
