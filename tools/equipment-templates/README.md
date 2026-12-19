# Catalogo dei template dei dispositivi

Genera i pacchetti in `database/equipment-templates/`, installati con
`php artisan templates:catalog` e importabili anche da *Template → Importa*.

```bash
git clone --depth 1 --filter=blob:none --no-checkout \
  https://github.com/netbox-community/devicetype-library.git /tmp/lib
cd /tmp/lib && git sparse-checkout set --no-cone '/device-types/' && git checkout
python3 tools/equipment-templates/generate.py /tmp/lib   # dalla radice di Trama; serve PyYAML
```

- `rules.py`: quali modelli della libreria NetBox (licenza CC0) entrano e con
  quale tipo; qui si aggiungono produttori e si correggono errori (`FIXES`).
- `manual.py`: schede scritte a mano per ciò che la libreria non copre.
- `generate.py`: conversione nel formato dei pacchetti.

Versione della libreria usata: commit
`c42266a9adb1222dd245a389cd94e5e5607f504b` (18 dicembre 2026).

Gli uuid sono stabili: rigenerare non crea doppioni. Se cambia il contenuto
di template già distribuiti, aumenta la loro revisione (`rev` in `manual.py`):
le installazioni esistenti aggiornano solo con una revisione più alta.
