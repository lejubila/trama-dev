# FASE 10 — Cablaggio visuale

> Obiettivo: creare, modificare e togliere le connessioni vedendo le porte dei
> dispositivi, invece di sceglierle da elenchi. Due punti di accesso: il **banco
> di cablaggio** (porte di uno o due rack/locali) e la modalità **Collega**
> nella topologia.

## Decisioni prese

| Tema | Decisione |
|---|---|
| Ordine | prima il banco, poi la topologia |
| Cosa mostra il banco | un rack o un locale, con la possibilità di **affiancarne un secondo** |
| Porte non compatibili | attenuate; si possono collegare solo **con una conferma** |
| Porte occupate | mai collegabili: prima si scollega il cavo esistente |
| Cavi sulla vista rack | non si fanno: in 1U le porte sarebbero troppo piccole. Dal rack un pulsante apre il banco |
| Wizard attuale | resta, e usa le stesse regole |
| Ruoli | admin e tecnico collegano; il cliente vede il banco in sola lettura |
| Database e librerie | nessuna migration, nessuna nuova dipendenza |

## Regole di compatibilità

Oggi stanno in un metodo privato del wizard e mescolano due cose diverse. Si
separano in `App\Services\Connections\PortCompatibility`:

- **Compatibilità** (vale ovunque): stesso media; un retro solo con un retro;
  un fronte o una porta normale mai con un retro.
- **Vicinanza** (stesso rack, o stesso locale per chi non è in un rack): serve
  solo ad accorciare l'elenco del wizard. Nel banco non si applica, perché le
  dorsali collegano proprio rack e locali diversi.

Il comportamento del wizard non cambia.

Non compaiono, perché non hanno un cavo: macchine virtuali, interfacce
`virtual`, porte wireless.

## Banco di cablaggio

`App\Livewire\Connections\Bench`, rotta `connections/bench`
(`?a=` e `?b=` con valori `rack-3`, `room-7` o `none`; `?equipment=` apre il
posto in cui si trova il dispositivo). Un locale comprende i suoi rack e ciò che
sta fuori dai rack; un dispositivo già visibile sul lato A non si ripete sul B.

### Disegno
- Un pannello per dispositivo, nell'ordine in cui sta nel rack (dall'alto);
  in fondo quelli non montati del locale.
- Porte come caselle con il nome abbreviato, ordinate per `index` e poi per
  nome in **ordine naturale** (p2 prima di p10: molte porte esistenti hanno
  `index` 0). Le porte in fibra hanno una forma diversa, non solo un colore.
- Patch panel e prese: riga del fronte e riga del retro allineate.
- Porta occupata: del colore del cavo. Al passaggio o al tocco mostra l'altro
  estremo.
- Linee dei cavi: solo quelli della porta o del dispositivo selezionato, con
  un comando per mostrarli tutti. Con 170 porte, averle tutte sempre visibili
  sarebbe illeggibile.
- Su telefono: i due lati uno sotto l'altro e porte di almeno 40 px. Le porte
  vanno a capo invece di scorrere in orizzontale, così si vedono tutte.

### Collegare
- **Trascinando** da porta a porta, oppure **toccando** la prima e poi la
  seconda. Da tastiera: frecce, Invio, Esc.
- Scelta la prima porta, quelle compatibili restano accese e le altre si
  attenuano.
- Scelta la seconda si apre il riquadro del cavo (tipo, lunghezza, etichetta,
  colore, note, tag: gli stessi campi del wizard). Ripropone i valori
  dell'ultimo cavo, tranne etichetta e note. Il tipo proposto segue il media:
  oggi è `utp_cat6` anche per la fibra.

### Cavo esistente
Toccando una porta occupata: estremi, dati del cavo, *Modifica*, *Dismetti*,
*Scollega* (con conferma), e salto all'altro estremo.

### In serie
- Si sceglie la prima porta di partenza, la prima di arrivo e quante porte.
- Anteprima riga per riga: `p01 → 01`, con le porte occupate o non compatibili
  segnalate. Si può togliere una riga; le occupate sono già escluse.
- Etichetta con numerazione automatica (`%`, come nei nomi multipli delle
  interfacce).
- Un'unica transazione: o tutti i cavi o nessuno. Se nel frattempo una porta è
  stata occupata non si salva nulla e l'anteprima si aggiorna.
- Al massimo 100 cavi per volta.

## Topologia: modalità "Collega"

- Pulsante nella barra, solo per admin e tecnico. Finché è attiva,
  trascinare da un dispositivo non lo sposta ma tira un cavo; in alternativa
  si toccano i due dispositivi.
- Si apre un riquadro con le porte libere dei due dispositivi, disegnate come
  nel banco, e gli stessi campi del cavo.
- Dopo il salvataggio la mappa si aggiorna senza spostare i dispositivi.
- Non disponibile sugli snapshot e sui nodi Wi-Fi, VPN e macchine virtuali.

## Architettura

- `App\Services\Connections\PortCompatibility` — regole, usate da wizard,
  banco e topologia.
- `App\Services\Connections\BenchData` — pannelli, porte e cavi di un rack o
  locale, con un numero fisso di query.
- `App\Actions\Connections\ConnectInSeries` — collegamento multiplo, sopra
  `ConnectionService`.
- `ConnectionService::connect()` blocca le due interfacce durante il
  controllo. Gli indici del database vedono la stessa porta due volte come
  partenza, o due volte come arrivo, ma non una volta in ciascun ruolo: due
  persone insieme potrebbero occuparla entrambe.
- `resources/js/alpine/patch-bench.js` — trascinamento, selezione e linee
  SVG. Nessuna regola qui: la compatibilità si verifica sul server a ogni
  salvataggio.
- `resources/views/components/port-panel.blade.php` — pannello porte,
  condiviso tra banco e topologia.

## Passi (un commit + test per ciascuno, stop a fine passo)

1. **Base comune** — `PortCompatibility`, blocco delle porte nel servizio,
   wizard adattato. Test: tutte le combinazioni di lato e media, wizard
   invariato, porta occupata nel ruolo opposto.
2. **Banco in sola lettura** — pagina, pannelli, cavi esistenti, secondo lato,
   accessi da connessioni, rack, locale e dispositivo. Test: isolamento tra
   clienti, ruoli, ordine delle porte, numero di query.
3. **Collegare, modificare, scollegare** — trascinamento, tocco, tastiera,
   riquadro del cavo. Test Livewire e prova nel browser su desktop e telefono.
4. **In serie** — anteprima e transazione unica. Test: porte occupate, media
   misti, limite, annullamento completo in caso di errore.
5. **Topologia e chiusura** — modalità Collega, guida in linea, testi it/en,
   CHANGELOG, versione **1.2.0** e note di rilascio in inglese.

## Stato

Completata nella versione **1.2.0**. Rispetto al piano:

- Topologia: il riquadro mostra tutte le porte dei due dispositivi, non solo
  quelle libere. È lo stesso banco, quindi permette anche il collegamento in
  serie e di modificare o togliere i cavi esistenti, e resta aperto per
  tirarne altri.
- *Collega* manca nella pagina di uno snapshot, ma c'è quando lo si riapre
  nella topologia live: lì i cavi si creano sui dati attuali.
- L'ordine naturale delle porte vale anche nella scheda del dispositivo e nel
  menu della topologia.
- La logica comune sta nel trait `Connections\Concerns\PatchesPorts` e nelle
  viste `livewire/connections/partials`.
