# Actualizare automată din Git

`registratura-deploy` ține un server GETA la zi cu un depozit Git. Un timer systemd verifică la fiecare 3 minute dacă a apărut ceva nou. Când găsește o versiune nouă:

1. verifică sintaxa fișierelor PHP;
2. face o copie a versiunii instalate;
3. înlocuiește `public src views sql bin docs` în `/opt/registratura`;
4. verifică pagina de autentificare.

Dacă verificarea eșuează, revine singur la versiunea anterioară și nu mai reîncearcă acea versiune. `config.php`, `storage/`, nginx și PHP-FPM nu sunt atinse.

## De unde se preiau actualizările

Se aleg în `/etc/registratura-deploy.conf`, prin `REPO` și `BRANCH`:

| Vrei să instalezi | REPO | BRANCH |
|---|---|---|
| versiunile publicate ale proiectului (recomandat) | `https://github.com/Platinium-Network-SRL/registratura.git` | `@versiuni` |
| modificările tale, când decizi tu | `git@github.com:CONTUL-TAU/registratura.git` (fork-ul tău) | `production` |
| modificările tale, la fiecare push | fork-ul tău | `main` |

- **`@versiuni`** urmărește ultima versiune publicată (tag-urile `vAAAA.LL.ZZ.NN`, listate în [Releases](https://github.com/Platinium-Network-SRL/registratura/releases)), nu fiecare modificare în lucru. Depozitul este public, deci nu e nevoie de cheie.
- **Fork-ul tău**: lucrezi pe `main`, iar serverul instalează doar ce trimiți pe `production`:

  ```bash
  git push                          # main: doar în Git
  git push origin main:production   # publicare: serverul o preia în cel mult 3 minute
  ```

## Instalare pe server

După `install.sh`, din directorul cu codul:

```bash
install -m 755 deploy/registratura-deploy /usr/local/sbin/
install -m 644 deploy/registratura-deploy.conf /etc/          # alege REPO și BRANCH, pune domeniul în HEALTH
install -m 644 deploy/registratura-deploy.{service,timer} /etc/systemd/system/
mkdir -m 700 /var/lib/registratura-deploy
```

Doar pentru un depozit privat (de exemplu fork-ul tău, dacă e privat), accesul se face cu o cheie de deploy, numai pentru citire:

```bash
ssh-keygen -t ed25519 -N '' -C registratura-deploy -f /root/.ssh/registratura_deploy
cat /root/.ssh/registratura_deploy.pub    # GitHub › depozitul › Settings › Deploy keys › Add (fără „Allow write access”)
ssh-keyscan github.com > /var/lib/registratura-deploy/known_hosts
```

Apoi pornește verificarea periodică:

```bash
systemctl daemon-reload && systemctl enable --now registratura-deploy.timer
```

## Urmărire și intervenții

```bash
journalctl -u registratura-deploy -n 20     # ce s-a întâmplat
systemctl start registratura-deploy         # verifică acum, fără să aștepți timer-ul
registratura-deploy --retry                 # reîncearcă o versiune care a eșuat
registratura-deploy --migrate               # backup, aplică migrările din sql/migrations, apoi instalează
registratura-deploy --schema-ok             # după aplicarea manuală a modificărilor din sql/
```

- Dacă versiunea nouă aduce migrări (fișiere noi în `sql/migrations`), actualizarea automată se oprește și scrie în jurnal ce ai de făcut. Rulezi `registratura-deploy --migrate`: face backup, aplică migrările și instalează versiunea. Migrările pot fi rulate de mai multe ori fără efecte nedorite.
- Pentru alte schimbări în `sql/`, aplici manual modificarea în baza de date, apoi rulezi `--schema-ok`.
- Pachetele noi de sistem (de exemplu o extensie PHP cerută de o versiune nouă) nu se instalează automat; notele versiunii le menționează.
- Versiunea instalată și commit-ul ei apar în aplicație, la **Setări › Despre aplicație**.
- Scriptul de instalare automată nu se actualizează singur: după ce îl modifici în depozit, copiază-l din nou în `/usr/local/sbin/`.
