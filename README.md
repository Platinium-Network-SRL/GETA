# Registratură

Aplicație web de registratură pentru evidența documentelor de intrare, de ieșire și interne.

Cerințe: PHP 8.1+, MariaDB 10.6+, nginx
Dependențe externe: niciuna (fără framework, fără Composer, toate resursele sunt servite local).
Această abordare reduce suprafața de atac și dependența de terți și permite funcționarea integrală în rețeaua internă, fără acces la internet.

## Instalare

Server sau container LXC curat, Debian 12/13 ori Ubuntu 22.04/24.04 (2 vCPU, 2 GB RAM; discul după volumul scanărilor).

```bash
unzip registratura.zip && cd registratura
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

Administrare, backup, restaurare, e-mail, antivirus: `docs/ADMINISTRARE.md`.

## Rulare locală cu Docker

```bash
cp .env.example .env      # apoi completează valorile (openssl rand -hex 32 pentru APP_KEY)
docker compose up -d --build
docker compose exec -u www-data app php bin/console.php create-admin admin "Administrator"
```

Aplicația este la http://localhost:8080, iar ultima comandă afișează parola temporară. Codul din `public`, `src`, `views` și `bin` este montat direct, deci modificările se văd fără reconstruirea imaginii.

- Oprire: `docker compose down`. Cu `-v` se șterg și baza de date, și fișierele.
- `sql/` se aplică doar la prima pornire, pe un volum gol.
- Erori: `docker compose logs` și `docker compose exec app sh -c 'tail storage/logs/*.log'`.

## Publicare pe server

Lucrezi și faci push pe `main` oricât; serverul instalează doar ce ajunge pe ramura `production`:

```bash
git push                          # main: doar în GitHub
git push origin main:production   # publicare: serverul o preia în cel mult 3 minute
```

Pe server, `registratura-deploy.timer` verifică ramura la 3 minute, cu o cheie de deploy doar pentru citire. La un commit nou: verifică sintaxa PHP, face backup, înlocuiește `public src views sql bin docs` în `/opt/registratura`, apoi verifică pagina de login. Dacă verificarea eșuează, revine singur la versiunea anterioară și nu mai reîncearcă acel commit.

```bash
ssh root@SERVER journalctl -u registratura-deploy -n 20   # ce s-a întâmplat
ssh root@SERVER registratura-deploy --retry               # reîncearcă un commit eșuat
ssh root@SERVER registratura-deploy --schema-ok           # după aplicarea manuală a modificărilor din sql/
```

Dacă `sql/` s-a schimbat, publicarea se oprește până aplici manual migrarea în baza de date. `config.php`, `storage/`, nginx și PHP-FPM nu sunt atinse; schimbările lor cer `install.sh`.

Fișierele sunt în `deploy/`. Pe un server nou, după `install.sh`: cheia `/root/.ssh/registratura_deploy` adăugată ca deploy key în GitHub, `mkdir -m 700 /var/lib/registratura-deploy && ssh-keyscan github.com > /var/lib/registratura-deploy/known_hosts`, apoi:

```bash
install -m 755 deploy/registratura-deploy /usr/local/sbin/
install -m 644 deploy/registratura-deploy.conf /etc/          # completează REPO și domeniul din HEALTH
install -m 644 deploy/registratura-deploy.{service,timer} /etc/systemd/system/
systemctl daemon-reload && systemctl enable --now registratura-deploy.timer
```

## Modificări ale codului

Acest depozit este întreținut de Platinium Network SRL și nu primește modificări directe. Dacă vrei să adaptezi aplicația, fă un fork în contul tău și lucrează acolo, respectând licența de mai jos.

## Licență

Copyright © 2026 Platinium Network SRL

Aplicația registratură este software liber: îl poți folosi, modifica și redistribui în condițiile [GNU Affero General Public License, versiunea 3](LICENSE). Dacă oferi unor utilizatori o versiune modificată prin rețea (de exemplu, ca serviciu web), trebuie să le pui la dispoziție și codul sursă al acelei versiuni.

Programul este oferit fără nicio garanție. Componentele terțe (generatorul de coduri QR, fontul Archivo, iconițele Lucide) au licențele lor, în [THIRD-PARTY-NOTICES.txt](THIRD-PARTY-NOTICES.txt).
