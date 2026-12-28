# GETA

**Gestiune, Evidență, Termene, Alerte.** Registratura firmei, pe serverul tău.

Aplicație web pentru evidența documentelor de intrare, de ieșire și interne, cu evidența contractelor (termene, avertizări, dosar cu fișiere și documente) și instrumente pentru GDPR (raport pentru o persoană, anonimizare, ștergere definitivă, termene de păstrare).

- **Gestiune**: înregistrare, repartizare, rezolvare și clasare, cu roluri și drepturi
- **Evidență**: numerotare automată, registru, căutare și în textul scanărilor, jurnal de audit semnat
- **Termene**: termen și responsabil pentru fiecare document, termene de păstrare
- **Alerte**: notificări în aplicație și pe e-mail pentru documente și contracte

Cerințe: PHP 8.1+, MariaDB 10.6+, nginx
Dependențe externe: niciuna (fără framework, fără Composer, toate resursele sunt servite local).
Această abordare reduce suprafața de atac și dependența de terți și permite funcționarea integrală în rețeaua internă, fără acces la internet.

## Capturi de ecran

Date de exemplu, fictive.

![Ecranul „Astăzi”: documentele de rezolvat, contractele care expiră și înregistrările recente](docs/capturi/astazi.png)

| | |
|---|---|
| ![Lista documentelor, cu filtre](docs/capturi/documente.png) | ![Un document: date, fișiere, repartizare și rezolvare](docs/capturi/document.png) |
| ![Înregistrarea unei intrări](docs/capturi/inregistrare.png) | ![Contractele și termenele lor](docs/capturi/contracte.png) |

<img src="docs/capturi/telefon.png" alt="GETA pe telefon" width="260">

## Instalare

Server sau container LXC curat, Debian 12/13 ori Ubuntu 22.04/24.04 (2 vCPU, 2 GB RAM; discul după volumul scanărilor).

```bash
git clone https://github.com/Platinium-Network-SRL/GETA.git && cd GETA
git checkout "$(git tag -l 'v*' --sort=-v:refname | head -1)"    # ultima versiune publicată
sudo ./install.sh --domain registratura.firma.ro --company "Firma SRL" --admin admin --admin-name "Prenume Nume"
```

La final se afișează parola temporară a administratorului; se schimbă la prima autentificare.

| Situație | Opțiune |
|---|---|
| Certificat propriu | `--cert fullchain.pem --key privkey.pem` |
| În spatele unui reverse proxy care termină TLS | `--behind-proxy IP_PROXY` (nginx ascultă pe 80 și acceptă doar acel IP) |
| Niciuna | certificat autosemnat, de înlocuit în `/etc/ssl/registratura/` |

Reverse proxy-ul trebuie să trimită `Host` și `X-Forwarded-For`.

## Primii pași

1. **Setări**: denumirea, datele și logo-ul companiei (PNG, JPEG sau WebP).
2. **Registre › Modifică › Continuă numerotarea existentă**, dacă treci de pe hârtie în cursul anului.
3. **Departamente**, apoi **Utilizatori**. Fiecare cont primește o parolă temporară, afișată o singură dată.
4. **Tipuri de documente**: verifică termenele de rezolvare și de păstrare. Cele inițiale sunt orientative; pune-le în acord cu nomenclatorul arhivistic al companiei.
5. **Contracte › Câmpuri**, dacă vrei să urmărești la contracte și alte informații decât cele standard. Drepturile „Contracte” se dau din **Roluri și drepturi**.

Manualul de utilizare pentru angajați: `docs/MANUAL.md`. Administrare, backup, restaurare, e-mail, antivirus: `docs/ADMINISTRARE.md`. Autentificarea prin Active Directory se configurează din **Setări**.

## Rulare locală cu Docker

```bash
cp .env.example .env      # apoi completează valorile (openssl rand -hex 32 pentru APP_KEY)
docker compose up -d --build
docker compose exec -u www-data app php bin/console.php create-admin admin "Administrator"
```

Aplicația este la http://localhost:8080 (portul se schimbă cu `HTTP_PORT` în `.env`), iar ultima comandă afișează parola temporară. Codul din `public`, `src`, `views` și `bin` este montat direct, deci modificările se văd fără reconstruirea imaginii.

- Oprire: `docker compose down`. Cu `-v` se șterg și baza de date, și fișierele.
- `sql/` se aplică doar la prima pornire, pe un volum gol.
- Erori: `docker compose logs` și `docker compose exec app sh -c 'tail storage/logs/*.log'`.

## Versiuni și actualizare

Versiunile au forma `AAAA.LL.ZZ.NN` (data publicării și numărul ei din acea zi). Lista lor, cu modificările fiecăreia, este în [Releases](https://github.com/Platinium-Network-SRL/GETA/releases) și în `CHANGELOG.md`. Versiunea instalată apare în meniul aplicației.

Actualizarea se poate face manual, rulând din nou `install.sh` din versiunea nouă, sau automat: serverul preia singur fiecare versiune publicată, cu verificare și revenire la versiunea anterioară dacă ceva nu merge. Pașii sunt în `docs/publicare.md`.

## Modificări ale codului

Acest depozit este întreținut de Platinium Network SRL și nu primește modificări directe. Dacă vrei să adaptezi aplicația, fă un fork în contul tău și lucrează acolo, respectând licența de mai jos.

## Licență

Copyright © 2026 Platinium Network SRL

GETA este software liber: îl poți folosi, modifica și redistribui în condițiile [GNU Affero General Public License, versiunea 3](LICENSE). Dacă oferi unor utilizatori o versiune modificată prin rețea (de exemplu, ca serviciu web), trebuie să le pui la dispoziție și codul sursă al acelei versiuni.

Licența acoperă codul, nu și numele sau sigla GETA. Versiunile modificate și redistribuite trebuie să folosească alt nume și să arate clar că sunt modificate.

Programul este oferit fără nicio garanție. Componentele terțe (generatorul de coduri QR, fontul Archivo, iconițele Lucide) au licențele lor, în [THIRD-PARTY-NOTICES.txt](THIRD-PARTY-NOTICES.txt).
