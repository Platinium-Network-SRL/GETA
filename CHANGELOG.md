# Istoricul versiunilor

## 2026.12.28.16

- Fragmentul din fișiere se caută în toate fișierele potrivite; schimbarea perioadei de prelungire păstrează ziua contractului; anonimizarea scoate CNP-ul și din căutare

## 2026.12.28.15

- Salvarea automată arată motivul când documentul nu mai poate fi modificat

## 2026.12.28.14

- Autoverificarea acoperă și codurile 2FA
- Căutarea găsește documentele după CUI-ul adăugat ulterior; unirea corespondenților alege prin completare automată

## 2026.12.28.13

- Căutarea citește doar fișierul care conține cuvântul; prelungirea automată nu mai scrie în jurnal fără modificare; valorile cu zecimale sunt numere în Excel; curățenie

## 2026.12.28.12

- Unirea corespondenților mută și contractele; valoarea contractului acceptă și punct zecimal

## 2026.12.28.11

- Prelungirea automată se calculează de la data de expirare inițială; install.sh copiază codul după migrări

## 2026.12.28.10

- Prelungirea contractelor păstrează ziua, migrările vechi nu se mai rerulează, autoverificare la actualizare

## 2026.12.28.09

- Update README to remove specific installation details
- Adresa depozitului cu majuscule: GETA

## 2026.12.28.08

- Sigla GETA în meniu și depozitul redenumit geta
- Modul Geta: mesaje mai prietenoase, opțional
- Documentația folosește numele GETA
- Numele aplicației devine GETA

## 2026.12.28.07

- Ajutor în meniul din stânga

## 2026.12.28.06

- Ajutor: manualul în aplicație, cu cuprins, și îndrumarul fiecărei pagini în butonul „?” din bara de sus; manualul acoperă și corespondenții și administrarea
- Manual de utilizare

## 2026.12.28.05

- Interfață: chenare de câmp mai vizibile, acțiunile documentului mai sus pe telefon, meniu „⋯” pentru fișiere, câmpuri obligatorii marcate, un singur buton principal, butoane de 44 px pe telefon, încărcare automată la contracte

## 2026.12.28.04

- Date personale (GDPR): ștergere definitivă a fișierelor, anonimizarea corespondenților și a conturilor, raport pentru cererile de acces, CNP validat și mascat, ștergerea automată a IP-urilor din jurnal și a notificărilor vechi, termen de păstrare pentru contracte, pagină de informare

## 2026.12.28.03

- release.sh: semnalează migrările care se aplică cu registratura-deploy --migrate
- Evidența contractelor: dosar cu fișiere și documente din registratură, câmpuri definite de administrator, avertizări înainte de expirare și de termenul de denunțare, prelungire automată, export Excel; migrări aplicate automat la instalare și cu registratura-deploy --migrate
- Formulări mai clare în interfață; acord corect la numere în căutare și încărcare (1 rezultat, 25 de rezultate)
- „Spre știință” devine „Pentru informare”
- Documentația de publicare mutată în docs/publicare.md, pentru depozitul public; actualizare automată din versiunile publicate (BRANCH=@versiuni); instalare cu git clone
- README: modificările se fac într-un fork propriu

## 2026.12.28.02

- Autentificare prin Active Directory (LDAPS/StartTLS), configurabilă din Setări: conturi create automat după grupurile AD, mod mixt sau doar domeniu, test de conexiune, recuperare din consolă (auth-local)
- Păstrarea autentificării până la 30 de zile, configurabilă din Setări; deconectarea celorlalte dispozitive din Profil

## 2026.12.28.01

- Versiuni de forma AAAA.LL.ZZ.NN (data publicării + numărul zilei)
- Versiunea aplicației în meniu și în Setări › Despre aplicație; script pentru versiuni noi (tools/release.sh)
- Favicon și pictograma pentru telefon generate din logo-ul companiei (extensia gd)
- Încărcare automată a fișierelor și salvare automată la modificarea documentului
- Previzualizare fișiere într-o fereastră: PDF, imagini cu zoom și rotire, Excel/CSV ca tabel, Word/ODT/PowerPoint ca text, arhive; căutare în conținut
- Logo-ul companiei, încărcat din Setări: în meniu, la autentificare și în registrul tipărit
- Clarify application description in README
- Update README with security and installation details
- Revise README for clarity and detail
- Registratură, prima versiune publică

