# Manual de utilizare

Ghid scurt pentru cei care lucrează zilnic în Registratură. Instalarea și administrarea serverului sunt descrise separat, în documentația tehnică.

Ce vezi și ce poți face depinde de rolul primit de la administrator. Dacă lipsește un buton sau un meniu descris aici, contul tău nu are dreptul respectiv.

## Autentificarea

- Intră cu numele de utilizator și parola primite. La prima autentificare aplicația îți cere să schimbi parola temporară.
- **Păstrează-mă autentificat** te ține conectat pe acel dispozitiv cel mult 30 de zile. Nu bifa opțiunea pe un calculator folosit și de alții.
- Din **Contul meu** (pictograma din dreapta sus) poți:
  - schimba parola;
  - activa autentificarea în doi pași, cu o aplicație de tip Authenticator;
  - alege notificările primite pe e-mail;
  - vedea dispozitivele conectate și deconecta unul dintre ele.

## Ecranul „Astăzi”

Pagina de start arată ce ai de făcut:
- documentele care așteaptă repartizarea;
- documentele repartizate ție, cu termenele depășite marcate cu roșu;
- contractele care expiră sau trebuie denunțate curând;
- ultimele documente înregistrate.

## Înregistrarea unui document

1. Apasă **Înregistrează** (sus, dreapta) și alege tipul: intrare, ieșire sau document intern.
2. Completează câmpurile obligatorii, marcate cu `*`:
   - **Expeditorul** (sau destinatarul): scrie numele ori CUI-ul și alege din listă. Dacă nu există, se adaugă automat.
   - **Obiectul**: pe scurt, despre ce este documentul.
3. Adaugă fișierele: trage-le în zona de fișiere sau apasă **alege-le**. Sunt acceptate PDF, imagini, documente Office și e-mailuri.
4. Opțional, completează:
   - tipul documentului;
   - numărul și data documentului primit;
   - termenul de rezolvare;
   - cuvintele cheie;
   - accesul (**Confidențial** restrânge cine îl poate vedea).
5. Apasă **Înregistrează**. Numărul și data se atribuie automat. Pentru mai multe documente la rând, folosește **Înregistrează și continuă cu altul**.

După înregistrare apare ștampila cu numărul. **Etichetă** tipărește o etichetă cu numărul și un cod QR, de lipit pe documentul pe hârtie. Codul QR deschide documentul în aplicație.

Modificările unui document existent (butonul **Modifică**) se salvează automat.

## Lucrul cu un document

Pe pagina documentului:

- **Repartizează**: alegi departamentul sau persoana, scrii rezoluția și termenul. Cu **Pentru informare** dai acces la document și altor colegi, fără ca ei să aibă ceva de făcut.
- **Preia în lucru**: arată că te ocupi de document.
- **Finalizează**: notezi pe scurt cum a fost soluționat.
- **Clasează la dosar**: documentul rezolvat intră în arhivă. Se poate redeschide la nevoie.
- **Răspunde**: deschide formularul pentru documentul de răspuns, deja legat de cel inițial.
- **Leagă de alt document**: leagă două înregistrări care țin de același subiect.
- **Comentarii**: pentru note interne despre document.
- **Anulează înregistrarea**: numărul rămâne ocupat în registru, marcat ca anulat, cu motivul trecut.

Stările unui document sunt, în ordine: Înregistrat → Repartizat → În lucru → Finalizat → Clasat (sau Anulat).

**Fișierele** se previzualizează direct în pagină cu **Previzualizează**: PDF, imagini, Word, Excel, e-mailuri și text, cu mărire și căutare în conținut. Fișierele noi se încarcă imediat ce le alegi.

Meniul **⋯** de lângă un fișier are două opțiuni:
- **Retrage fișierul**: fișierul nu mai apare în listă, dar rămâne păstrat și vizibil în istoric.
- **Șterge definitiv** (doar pentru cine are dreptul „Date personale”): fișierul dispare de pe server și nu mai poate fi recuperat.

**Istoricul** de la baza paginii arată cine a făcut fiecare acțiune și când.

## Căutarea

- Câmpul de căutare din partea de sus caută după număr, obiect, corespondent și chiar în textul fișierelor. Tasta `/` mută cursorul direct în el.
- În **Documente** poți filtra după direcție, stare și perioadă. Mai multe criterii găsești la **Mai multe filtre**.
- Pentru expresii exacte folosește ghilimele: `"act adițional"`. Ca să excluzi un cuvânt, pune minus în fața lui: `-storno`.
- Căutările folosite des se pot salva cu un nume și apar apoi ca scurtături deasupra listei.
- **Excel** exportă lista afișată.

## Contracte

**Contracte** ține evidența contractelor. Fiecare contract cuprinde:
- partenerul;
- numerele contractului (intern și la partener);
- datele de semnare, de intrare în vigoare și de expirare;
- valoarea, periodicitatea facturării și garanțiile;
- câmpurile suplimentare stabilite de administrator.

- **Prelungirea automată** și **termenul de denunțare** se calculează singure. Responsabilul primește notificare și e-mail înainte de expirare sau înainte de ultima zi în care contractul mai poate fi denunțat.
- Fiecare contract are un dosar. În el adaugi fișiere (contract, act adițional, anexe) și legi documente deja înregistrate, de exemplu facturi sau notificări.
- Când contractul se încheie, marchează-l din **Situație** ca **Încetat** sau **Reziliat**; din acel moment nu mai trimite avertizări.

## Notificări

Clopoțelul din dreapta sus arată notificările necitite. Primești notificare, și pe e-mail dacă ai ales asta, când:
- ți se repartizează un document, ție sau departamentului tău;
- primești un document pentru informare;
- un document înregistrat de tine este finalizat;
- se apropie sau trece termenul unui document;
- un contract de care răspunzi are nevoie de atenție.

## Rapoarte

Pentru cine are acces la **Rapoarte**:
- **Registrul**: tipărirea registrului pe o perioadă, pentru arhivă sau control.
- **Termene de păstrare**: documentele și contractele al căror termen legal de păstrare a expirat. Fișierele lor se pot elimina pe baza unui proces-verbal.
- **Date despre o persoană**: pentru cererile primite conform GDPR. Găsește tot ce conține aplicația despre o persoană și exportă rezultatul în Excel. Fiecare căutare se înregistrează în jurnalul de audit.

## Corespondenți

Lista firmelor, instituțiilor și persoanelor de la care primești sau cărora le trimiți documente. De obicei se completează singură, la înregistrare.

- Deschide un corespondent ca să-i completezi CUI-ul sau CNP-ul, adresa, e-mailul și telefonul. CNP-ul este verificat și apare mascat în liste.
- **Unește cu alt corespondent** rezolvă dublurile: documentele trec la corespondentul ales, iar numele scris deja în registru rămâne neschimbat.
- **Anonimizează** (doar cu dreptul „Date personale”) șterge datele de contact ale unei persoane, la cererea ei sau când nu mai sunt necesare.

## Administrare

Paginile de mai jos sunt pentru administratori.

### Utilizatori

- **Utilizator nou**: completezi numele, departamentul și rolul. Parola temporară se afișează o singură dată; utilizatorul o schimbă la prima autentificare.
- **Resetează parola** și **Resetează 2FA** ajută un coleg care și-a uitat parola sau și-a pierdut telefonul.
- Pentru un angajat plecat, dezactivează contul. Istoricul acțiunilor lui rămâne. După ce nu mai e nevoie de datele lui, contul se poate anonimiza.
- La registrele restricționate, bifează aici registrele la care are acces fiecare persoană.

### Roluri și drepturi

- Tabelul arată ce poate face fiecare rol. Apasă pe un rol ca să-i schimbi drepturile.
- Indiferent de rol, fiecare vede documentele pe care le-a înregistrat, le-a primit spre rezolvare sau pentru informare.
- Dă fiecăruia doar drepturile de care are nevoie. Dreptul „Date personale” e potrivit doar pentru responsabilul cu protecția datelor.

### Departamente

Adaugă departamentele companiei, fiecare cu denumire și cod. Documentele se pot repartiza unui departament întreg, iar rolurile cu acces la departament văd documentele acestuia.

### Registre

- Fiecare registru are numerotare proprie, reluată de la 1 în fiecare an. Un registru poate primi un prefix pentru număr.
- **Acces restricționat** limitează registrul la persoanele alese (de exemplu un registru de personal).
- **Continuă numerotarea existentă** se folosește când treci de la un registru pe hârtie în cursul anului: setezi următorul număr liber.

### Tipuri de documente

Fiecare tip are un termen de rezolvare (în zile), propus automat la intrări, și un termen de păstrare (în ani), calculat de la sfârșitul anului înregistrării. Un termen de păstrare gol înseamnă păstrare permanentă. Termenele trebuie să corespundă nomenclatorului arhivistic al companiei.

### Setări

- Denumirea, datele de identificare și logo-ul companiei. Logo-ul apare în meniu, pe pagina de autentificare și pe registrul tipărit.
- Avertizările înainte de termen, pentru documente și pentru contracte.
- Deconectarea după inactivitate și durata maximă a autentificării păstrate.
- **Date personale**: după cât timp se șterg IP-urile din jurnal și notificările vechi, cât timp se păstrează contractele încheiate și textul informării privind prelucrarea datelor, afișat pe pagina **Confidențialitate**.
- Autentificarea prin domeniu (Active Directory), dacă firma folosește una.

### Jurnal de audit

Înregistrează cine a făcut fiecare acțiune și când, inclusiv deschiderea documentelor confidențiale și a fișierelor. Intrările nu pot fi modificate sau șterse; fiecare este semnată și legată de cea anterioară, iar integritatea lanțului se poate verifica oricând. Caută după utilizator, acțiune sau perioadă.

## Bune practici

- Înregistrează documentele în ziua în care sosesc sau pleacă.
- Scrie obiectul clar și scurt, ca documentul să poată fi găsit ușor peste ani.
- Atașează întotdeauna scanarea documentului pe hârtie.
- Folosește **Confidențial** pentru documentele cu date sensibile (personal, salarizare, litigii).
- Nu împărți contul cu alți colegi. Toate acțiunile se înregistrează pe numele tău în jurnalul de audit.
- Închide sesiunea (**Contul meu › Ieși din cont**) când pleci de la un calculator comun.
