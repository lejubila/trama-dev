# FASE 9 — Template dei dispositivi

> Obiettivo: definire una volta un modello di dispositivo (tipo, produttore,
> modello, altezza in U, interfacce…) e usarlo per creare dispositivi già
> completi. I template esistono a livello globale e per singolo cliente, e si
> scambiano come pacchetti esportabili/importabili tra installazioni diverse.

## Decisioni prese

| Tema | Decisione |
|---|---|
| Chi gestisce i template globali | **admin e tecnico** (a differenza delle icone globali, che sono solo admin) |
| Chi gestisce i template di un cliente | admin e tecnico |
| Ruolo cliente | non vede i template: non crea dispositivi |
| Modifiche a un template | valgono **solo per i nuovi dispositivi**: creare da template è una copia, non un collegamento |
| Contenuto del template | dati del dispositivo + interfacce, icona personalizzata, `custom_fields`, impostazioni VLAN delle porte. **Mai** IP, MAC, numero di serie, asset tag, firmware |
| Condivisione | pacchetti zip caricati a mano. Il formato resta adatto a un futuro catalogo remoto, che per ora non si fa |

## Modello dati

### `equipment_templates`
- `id`, `uuid` (unico, stabile tra installazioni: riconosce un template già importato)
- `tenant_id` nullable → `NULL` = template **globale**
- `name`, `type` (`EquipmentType`), `vendor`, `model`, `description`
- `position_u_height` (default 1), `mounted` (default true)
- `custom_fields` (json), `icon_path` (nullable)
- `revision` (int, +1 a ogni modifica), `source` (`local` / `imported`)
- `created_by` (user, nullable), timestamps
- Indici unici parziali come `device_icons`:
  `name WHERE tenant_id IS NULL` e `(tenant_id, name) WHERE tenant_id IS NOT NULL`

### `equipment_template_interfaces`
- `id`, `equipment_template_id` (cascade on delete)
- `name`, `type` (`InterfaceType`), `index`, `speed_mbps`, `media`, `connector`,
  `poe`, `vlan_mode`, `vlan_default`, `vlans_allowed` (json), `description`
- `backed_by_template_interface_id` (nullable, stesso template) per le
  sotto-interfacce VLAN
- Una porta `keystone` è **una sola riga**: le due metà front/rear nascono
  all'istanziazione tramite `CreateKeystonePair`
- Unico `(equipment_template_id, name)`

### `equipment.template_id`
FK nullable verso `equipment_templates`, `nullOnDelete`: tracciabilità di
quale template ha generato il dispositivo.

### Visibilità
Il model **non** usa `BelongsToTenant` (nasconderebbe i globali, come per
`DeviceIcon`). Uno scope dedicato `visibleToCurrentTenant()` restituisce
globali + template del tenant attivo; i template di un altro tenant non sono
mai visibili.

## Policy — `EquipmentTemplatePolicy`
- `viewAny` / `view` / `use`: `canManageData()` e, per un template di cliente,
  il tenant deve essere quello attivo
- `create` / `update` / `delete`: `canManageData()` (globali compresi)
- `export`: come `view`; `import`: `canManageData()`
- Model `Auditable`

## Passi (un commit + test per ciascuno, stop a fine passo)

1. **Modello dati** — migrations reversibili, model `EquipmentTemplate` e
   `EquipmentTemplateInterface`, factory, policy, scope di visibilità.
   Test: isolamento tra clienti, globali visibili a tutti, permessi per ruolo,
   unicità dei nomi.
2. **Gestione UI** — voce "Template" nella sezione Organizzazione,
   `Livewire/Templates/Index` (schede Globali / Cliente corrente, filtri,
   selezione multipla), `Templates/Edit` con editor delle interfacce
   (creazione multipla con `%`). Azioni: duplica, copia globale → cliente,
   copia cliente → globale, "Salva come template" dalla scheda di un
   dispositivo.
3. **Creazione da template** — action `CreateEquipmentFromTemplate`
   (transazione; keystone via `CreateKeystonePair`; remap del backing delle
   sotto-interfacce), campo "Da template" nei form di `Equipment/Index` e
   `Racks/Elevation` con anteprima delle interfacce. I valori del form
   sovrascrivono quelli del template.
4. **Export / import** — pacchetto `*.trama-templates.zip`:
   ```
   manifest.json  { format: "trama-equipment-templates", schema_version: 1,
                    app_version, exported_at,
                    templates: [ { uuid, revision, name, type, …,
                                   interfaces: [...], icon: "icons/<uuid>.svg" } ] }
   icons/…        (facoltativo)
   ```
   Nessun id del database né riferimento a clienti. Export di un template,
   di una selezione, di tutti i globali o di tutti quelli del cliente.
   Import: validazione (schema_version, valori degli enum, percorsi sicuri,
   icone SVG/PNG ripulite, limiti di dimensione) → anteprima con stato
   *nuovo* / *aggiornamento* / *conflitto* → conferma con destinazione
   (globale o cliente attivo) e strategia per i conflitti (salta,
   sovrascrivi, importa come copia). Un'unica transazione.
5. **Integrazioni** — sezione template in `TenantArchiveSchema`
   (+ `equipment.template_id`), parametro `template_id` facoltativo in API
   `/api/v1` e nello strumento MCP `create_equipment`, aggiornamento di
   `docs/DATA_MODEL.md`, CHANGELOG, versione **1.1.0**.

## Stato

Completata nella versione **1.1.0**. Rispetto al piano:

- Passo 4: l'`uuid` è unico per ambito (tra i globali e dentro ogni cliente),
  come il nome, così lo stesso pacchetto si importa sia tra i globali sia in
  più clienti. Lo stato *identico* si aggiunge a nuovo / aggiornamento /
  conflitto.
- Passo 5: oltre a `template_id`, l'API espone in sola lettura
  `GET /api/v1/equipment-templates` (e il dettaglio) e il server MCP lo
  strumento `list_equipment_templates`: senza, un client non avrebbe modo di
  scegliere il template.
- Sicurezza: il sanificatore SVG scritto per i pacchetti ora si applica a
  ogni immagine caricata e agli SVG dell'archivio di un cliente.
