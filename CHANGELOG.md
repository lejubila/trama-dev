# Changelog

Release numerate (SemVer, file `VERSION`) e, prima della 1.0.0, commit di
prodotto raggruppati per fase. Le fasi di sviluppo sono
descritte in `docs/PHASE_*.md`.

## [1.2.4] — 2026-12-31

### Connettore MCP

- Corretto: indicando il solo locale, un dispositivo esce dal rack anche se il
  locale è quello del rack. Prima restava dov'era, senza errori.
- I campi vero/falso accettano anche i testi `"true"` e `"false"`, che alcuni
  client inviano al posto dei valori.

## [1.2.3] — 2026-12-31

### API e connettore MCP

- Un dispositivo si può mettere sopra al rack (`on_top`), e `get_rack` e la
  risposta dell'API dicono quali dispositivi ci sono.
- Corretto: un dispositivo sopra al rack non si poteva più modificare, perché
  ogni modifica chiedeva la posizione in U.

## [1.2.2] — 2026-12-25

### Documentazione PDF

- Le porte keystone di patch panel e prese a muro occupano una sola riga, con
  le colonne *Connessione fronte* e *Connessione retro*; quella del retro ha
  uno sfondo diverso. Sostituisce la colonna *Lato*.

## [1.2.1] — 2026-12-24

### Documentazione PDF

- Le porte sono in ordine naturale (P2 prima di P10).
- Per patch panel e prese a muro la tabella ha la colonna *Lato* (fronte o
  retro) e le porte sul retro hanno uno sfondo leggermente diverso.
- Ogni locale inizia su una pagina nuova; il primo segue i dati della sede.
- In alto su ogni pagina, sotto il titolo del documento, c'è quello della
  sezione (sede e locale, Wi-Fi, VPN, topologie).
- Il titolo dell'elenco dei dispositivi non resta più da solo su una pagina.

### Topologia

- Nel menu di una porta (tasto destro sul dispositivo → porte) si sceglie dove
  mettere la sua scritta rispetto al cavo: *Automatica* (dal lato dove escono
  meno cavi del dispositivo), *Sopra* o *Sotto*. La scelta è salvata nel
  browser e negli snapshot.

### Dispositivi

- Nella scheda del dispositivo *Salva come template* è un pulsante con icona,
  così non si confonde con il link *Modifica* accanto.

### Banco di cablaggio

- Passando su una porta, e nel riquadro che compare quando la si sceglie, si
  vedono l'indirizzo IP della porta e quello della porta all'altro estremo del
  cavo. L'IP di gestione dei dispositivi non compare.
- Accanto al nome di ogni dispositivo un'icona apre la sua scheda in un'altra
  scheda del browser.
- Allo stesso modo si vede la configurazione VLAN della porta (modalità, VLAN
  predefinita e, per trunk e hybrid, le VLAN ammesse).
- *Mantieni i cavi già mostrati*: scegliendo un'altra porta, i cavi visti prima
  restano disegnati. Un secondo clic sulla stessa porta toglie il suo.
- *Mostra tutti i cavi* fa passare i cavi in corsie separate tra un dispositivo
  e l'altro, così si sovrappongono il meno possibile; togliendo *Non sovrapporre i cavi*
  tornano le linee dirette, e la scelta resta memorizzata nel browser. Scegliendo una porta o un
  dispositivo, i suoi cavi risaltano e gli altri sbiadiscono.
- Se il cavo finisce su un dispositivo non mostrato, il riquadro della porta
  propone di affiancare il suo rack o locale.
- Il locale compare accanto al nome di ogni dispositivo e, nel riquadro della
  porta, accanto all'altro estremo del cavo.

## [1.2.0] — 2026-12-19

### Cablaggio visuale (FASE 10)

- **Banco di cablaggio**, dalla pagina Connessioni e da rack, locale e
  dispositivo: le porte di uno o due rack o locali disegnate, con i cavi
  esistenti. Si collega trascinando da porta a porta, toccandole una dopo
  l'altra o da tastiera; toccando una porta occupata si modifica, si dismette
  o si toglie il cavo. Le porte non compatibili (rame/fibra, fronte/retro)
  richiedono una conferma. Il cliente lo vede in sola lettura.
- **Collegamento in serie**, fino a 100 cavi per volta: anteprima riga per
  riga, etichette numerate con `%` e un'unica transazione.
- **Modalità *Collega* nella topologia**: si tira un cavo da un dispositivo
  all'altro, o si toccano uno dopo l'altro, e si scelgono le porte. La mappa si
  aggiorna senza spostare i dispositivi.
- **Cavi dalla topologia**: un clic su una linea apre il dettaglio del cavo, da
  modificare, dismettere o scollegare; con i patch panel nascosti elenca tutti
  i cavi del percorso. Nel riepilogo del dispositivo ogni interfaccia mostra
  la sua connessione, e le connessioni si possono eliminare.
- Due nuove visite nella guida in linea, che creano un cavo passo passo:
  *Collega due porte dal banco* e *Collega due dispositivi dalla topologia*.

### Corretto

- Una porta non può più finire in due cavi attivi, nemmeno se due persone la
  collegano nello stesso momento, né riattivando un cavo dismesso quando una
  delle sue porte è già occupata.
- Porte ordinate per numero (eth1, eth09, eth10) anche nella scheda del
  dispositivo e nel menu della topologia.
- Topologia su telefono: la mappa non è più schiacciata dai filtri, la pagina
  non si allarga con gli indirizzi lunghi delle sedi e i pulsanti in alto non
  escono dallo schermo né si sovrappongono a schermo intero.
- Guida in linea su telefono: i moduli alti si possono scorrere e il riquadro
  della guida non copre più il pulsante per salvare.

## [1.1.0] — 2026-12-18

### Template dei dispositivi (FASE 9)

- Template di dispositivo con le loro interfacce, **globali** o del
  **cliente**, gestiti da admin e tecnico dalla nuova voce *Template*:
  editor delle interfacce con creazione multipla (`%` nel nome), duplica,
  copia tra globali e cliente, *Salva come template* dalla scheda di un
  dispositivo (senza seriale, IP, MAC).
- Creazione di un dispositivo da template, dal form dei dispositivi e dalla
  vista rack: interfacce, icona e campi personalizzati copiati in un'unica
  transazione, porte keystone come coppie front/rear. È una copia: le
  modifiche successive al template non toccano i dispositivi già creati.
- Export e import come pacchetto `*.trama-templates.zip` (un template, una
  selezione o un'intera scheda). L'import valida tutto il pacchetto, mostra
  un'anteprima (nuovo / aggiornamento / identico / conflitto) con l'azione
  per ciascun template e scrive in un'unica transazione.
- Catalogo di oltre 4.000 template pronti per tutti i tipi di dispositivo,
  da installare con `php artisan templates:catalog` (`--list`, `--remove`, o
  solo alcuni pacchetti). Il campo *Da template* è ora un unico campo di
  ricerca per produttore, modello o tipo, con i risultati e il
  filtro per tipo sotto. Dati in gran parte dalla libreria NetBox
  devicetype-library (CC0). In modalità demo il catalogo viene reinstallato a
  ogni ripristino.
- L'archivio di un cliente include i suoi template e il collegamento dei
  dispositivi al template da cui sono nati.
- API: `GET /api/v1/equipment-templates` e `template_id` in
  `POST /api/v1/equipment`. MCP: strumento `list_equipment_templates` e
  `template_id` in `create_equipment`.

### Topologia e interfaccia

- Riaprendo uno snapshot nella topologia live, un riquadro indica quanti
  dispositivi e connessioni sono stati aggiunti dopo il salvataggio. I nuovi
  sono evidenziati in verde, si possono nascondere e si possono includere
  anche quando i filtri dello snapshot li escludono.
- I dispositivi nuovi sulla mappa non si sovrappongono più tra loro o a
  quelli esistenti.
- Con "Nascondi patch panel / prese" ogni collegamento tra due dispositivi ha
  la sua linea: prima se ne vedeva uno solo per coppia, anche per i cavi
  diretti.
- Su schermi piccoli le finestre con i moduli non tagliano più la parte in
  alto quando sono più lunghe dello schermo.
- Su schermi piccoli le tabelle scorrono in orizzontale invece di essere
  tagliate.

### Sicurezza

- Le immagini SVG caricate (icone, planimetrie, foto dei rack) e quelle
  contenute negli archivi dei clienti vengono ripulite prima di essere
  salvate: restano solo elementi grafici, senza script, eventi o link
  esterni. Un SVG che non si può ripulire viene rifiutato. Gli SVG caricati
  prima di questa versione non vengono modificati.

### Aggiornamento

Richiede `php artisan migrate` (4 nuove migration) e `npm run build`.
Facoltativo: `php artisan templates:catalog` per installare il catalogo dei
template (vedi README).

## [1.0.0] — 2026-12-17

Prima release numerata. Da qui in avanti la versione segue SemVer: il
numero sta nel file `VERSION` nella root, è esposto come
`config('app.version')` e compare in fondo alla sidebar e sotto il form di
login.

- Patch panel ottici: le porte `keystone` ereditano il media scelto nel
  form (rame o fibra), quindi anche le porte in fibra hanno la coppia
  front/rear. Una porta già esistente senza rear, passata a `keystone` in
  modifica, ottiene la sua rear senza perdere il cavo sul front. Il media
  resta allineato tra front e rear.
- Wizard connessioni: da una rear si propongono solo rear dello stesso media.

## [phase-8] — 2026-05-09 — Polish & finalize

- Dashboard ricca: KPI sedi/rack/dispositivi/connessioni/% interfacce up,
  breakdown per tipo, salute (dispositivi non attivi + interfacce down),
  mappa sedi, ultime modifiche. Cache 60s per ridurre query.
- Ricerca globale in topbar: input debounced (300ms), risultati raggruppati
  per equipment/interfacce/sedi/connessioni. ilike + LIMIT 5 per gruppo,
  scoping al tenant attivo.
- Dark mode: toggle three-state (light/system/dark), preferenza persistita
  su `users.preferences` (jsonb), FOUC-safe via classe early sul `<html>`.
  `tailwind.config.js` impostato su `darkMode: 'class'`.
- Notifiche persistenti via canale `database` di Laravel: bell topbar con
  badge unread, dropdown con ultimi 8, pagina `/notifications` con storico
  paginato. `ImportEquipmentCsv` dispatcha `ImportCompleted` al termine.
- Mini-mappa room: `<x-room-map>` SVG che dispone i rack secondo le
  coordinate `position_x`/`position_y` con auto-fit del viewBox, mostrata
  sotto la pagina sede.
- Audit `composer audit` e `npm audit` puliti (1 abandoned transitive
  `doctrine/annotations` da `l5-swagger`, non azionabile).
- Test: 12 nuovi (Dashboard, GlobalSearch, ThemeToggle, Notifications);
  171 totali, tutti verdi.

## [phase-7] — 2026-05-09 — REST API

REST `/api/v1` autenticata via Sanctum + header `X-Tenant-Id`. Resources
JSON:API-ish, FormRequest condivisi tra Store/Update con `MakesOptionalOnUpdate`,
controller thin, integrazione `RackPlacementService` e `ConnectionService`
sull'API boundary. Token management endpoint + UI a
`/settings/api-tokens`. Rate limit 60/min keyed user.id. Swagger UI su
`/api/documentation`. Postman collection minimale in `docs/postman/`.
43 nuovi test (147 totali).

## [phase-6] — 2026-05-09 — Export/Import (CSV, PDF rack)

- Export CSV equipment via League\Csv, scoping per tenant.
- Export PDF rack: render del Blade `exports.rack-print` direttamente con
  `Browsershot::html()` (no signed URL roundtrip). Puppeteer installato come
  dev dependency con `PUPPETEER_SKIP_CHROMIUM_DOWNLOAD=true`.
- Import CSV equipment con preview → validation → transaction; site/room/rack
  auto-created se mancano. Tabella `imports` traccia lo storico con summary
  jsonb. `ImportEquipmentCsv` invia notifica all'utente.
- Cleanup file export schedulato `exports:cleanup --hours=24` ogni 03:00.
- 7 nuovi test (104 totali).

## [phase-5] — 2026-05-09 — Topology view (Cytoscape.js)

Vista `/topology`: grafo Cytoscape con cose-bilkent/dagre/breadthfirst/circle/grid.
Filtri sede/tipo/VLAN/status reattivi via Livewire+Alpine `$watch`. Drill-down:
tap node → drawer Equipment (riusa quello di FASE 4); double-tap → racks/{id}.
Mini-mappa via cytoscape-navigator. Export PNG client-side. 9 nuovi test
(97 totali).

## [phase-4] — 2026-05-09 — Rack elevation view

`<x-rack-elevation />` SVG con frame, U numbering bottom_up/top_down (label
flip, geometria invariante), equipment colorati per tipo, mini pallini
interfaccia. Drag &amp; drop con snap-to-U via `getScreenCTM` + soglia
anti-click 4px. Backend valida overlap/overflow/locked tramite
`RackPlacementService` e dispatcha toast errore. Drawer Equipment
(`equipment-clicked` listener) con tab Generale/Interfacce/Connessioni/Audit.
Flag `equipment.locked`. 8 nuovi test (88 totali).

## [phase-3] — 2026-05-09 — Livewire CRUD

CRUD via UI per Sites/Rooms (inline)/Racks/Equipment+Interfaces (inline)
/Connections (wizard 3-step)/Tags/Audit. Layout app con sidebar+toaster,
ogni save dispatcha evento `toast`. Audit Trail con filtro modello/evento.
Audit console abilitato in test (`AUDIT_CONSOLE=true`) per testare la
trail senza HTTP. 30 nuovi test (80 totali).

## [phase-2] — 2026-05-09 — Core data model

10 migrations (sites/rooms/racks/equipment/interfaces/connections/link_groups
/link_group_connection/tags/taggables) con FK e indici, vincolo `connections`
unique parziale active via due `CREATE UNIQUE INDEX ... WHERE status='active'`.
Enum dedicati (`EquipmentType`, `InterfaceMedia`, `ConnectionStatus`, ecc.).
Trait `TenantAuditable` snapshotta `tenant_id` su ogni audit row. Policy
condivise via `ChecksTenantMembership`. RackPlacementService, ConnectionService,
TopologyService. DemoDataSeeder costruisce ACME (17 equipment, 13 cavi) +
Beta (5 equipment, 3 cavi). 18 nuovi test (50 totali).

## [phase-1] — 2026-05-09 — Auth &amp; multi-tenancy

Breeze livewire stack. Migrations tenants/tenant_user/current_tenant_id.
TenantContext, TenantScope global scope, trait BelongsToTenant. SetCurrentTenant
middleware, switch route `/tenant/switch/{tenant}`. Spatie permission
`teams=true` con `team_foreign_key=tenant_id`. Audits column `tenant_id`.
Seeder demo: ACME Spa + Beta Srl, 3 utenti (admin/tecnico/cliente).
DB di test separato `trama_test`. 6 nuovi test (32 totali).

## [phase-0] — 2026-05-09 — Environment ready

Laravel 11.31, Docker Compose (app/nginx/postgres/redis/mailpit/scheduler/queue),
porta web :8081 (8080 occupata sull'host), host UID/GID nel build args
dell'immagine app, no named volume su storage. Pacchetti runtime + dev
installati. Pint + PHPStan livello 6 attivi.

## Cronologia commit

Vedi `git log --oneline` per la lista completa dei commit. Ogni fase ha
un commit dedicato con il riepilogo dei cambiamenti.
