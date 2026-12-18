# POS Pro · Sistem Menaxhimi i Pikës së Shitjes (v2.0)

PHP 8+ · MySQL/MariaDB · Bootstrap 5 · Chart.js — pa framework, gati për XAMPP.

## Instalimi në XAMPP (5 hapa)
1. Hap **XAMPP Control Panel** dhe nis **Apache** dhe **MySQL** (butoni *Start*).
2. Kopjo dosjen `POS-System` te `C:\xampp\htdocs\` (në Mac/Linux: `/Applications/XAMPP/htdocs/`).
3. Hap **http://localhost/phpmyadmin** → tab **Import** → zgjidh `database/pos_management.sql` → **Go**.
   (Skedari krijon vetë databazën `pos_management` dhe të dhëna demo.)
4. Nëse MySQL ka fjalëkalim, ndryshoje te `config/database.php` (parazgjedhja e XAMPP: user `root`, pa fjalëkalim).
5. Hap Google Chrome dhe shkruaj në shiritin e adresës: **http://localhost/POS-System/**

> Kujdes: shkruaje në shiritin e adresës (jo në kërkimin e Google). Duhet internet për Bootstrap, ikonat dhe grafikët (ngarkohen nga CDN).

## Llogaritë demo (fjalëkalimi: `password`)
| Roli | Email |
|------|-------|
| Administrator | admin@pos.local |
| Menaxher | manager@pos.local |
| Shitës | seller@pos.local |

## Çfarë ka brenda
- **Terminal POS**: produkte me kategori, kërkim, skanim barkodi (Enter), shportë me sasi, zbritje % ose fikse, klient + pikë besnikërie, pagesë (cash/kartelë/tjetër) me kusur, shitje në pritje, shkurtore F2/F4/F9, faturë termike për printim.
- **Dashboard**: KPI me krahasim me dje, objektiv ditor, grafikë 7/14/30 ditë, metodat e pagesës, më të shiturat, stok i ulët.
- **Shitjet**: filtra, kërkim, eksport CSV, detaje, rimbursim (kthen stokun dhe pikët).
- **Produktet**: SKU/barkod, çmim blerjeje, marzh, stok minimal, furnitor, rregullim stoku, import/eksport CSV, çaktivizim.
- **Kategoritë me ngjyra**, **Furnitorët**, **Klientët** (histori blerjesh, nivele, pikë), **Inventari** (regjistri i lëvizjeve + lista e furnizimit).
- **Raportet**: qarkullim, fitim, marzh, orët e pikut, kategoritë, shitësit, top produktet/klientët, eksport CSV, printim.
- **Administrim**: përdorues & role, regjistri i aktivitetit, cilësime (TVSH, monedha, pikat, limiti i zbritjes), profili.
- **Siguri**: prepared statements, CSRF, `password_hash`, mbrojtje nga brute-force, skadim sesioni, kontroll rolesh, mbrojtje e dosjeve `config/includes/database`.
- **Dizajn**: dark/light mode, menu e palosshme, paleta e komandave (**Ctrl+K**), njoftime stoku, responsive.

## Shënim
Importimi i `pos_management.sql` fshin tabelat ekzistuese dhe i krijon nga e para (si në versionin e vjetër).
