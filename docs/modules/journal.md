# Module Journal

**Interface utilisateur** : Oui

## Rôle

Journal de réflexion et collections.

## Emplacements

| Élément | Chemin |
|---|---|
| Code | `src/Journal/` |
| Templates | `templates/journal/` |
| Tests | `tests/Journal/` |

## Controller

`JournalController`

## Entity

`JournalCollection`, `ReflectionNote`

## Enum

`ReflectionType`

## Repository

`JournalCollectionRepository`, `ReflectionNoteRepository`

## Routes

| Nom | Méthode | URL |
|---|---|---|
| `api_journal_create_collection` | POST | `/api/journal/collections/create` |
| `api_journal_create_entry` | POST | `/api/journal/entries/create` |
| `api_journal_delete_collection` | DELETE | `/api/journal/collections/{id}` |
| `api_journal_delete_entry` | DELETE | `/api/journal/entries/{id}` |
| `api_journal_entries` | GET | `/api/journal/entries` |
| `app_journal` | ANY | `/journal` |

## Templates

`journal/index.html.twig`

## Exporter mon journal (01/12/2026)

- Bouton « Exporter mon journal » sous le titre de la page Journal → `/journal/export` (formulaire) →
  `/journal/export/fichier?periode=mois|trimestre|annee|tout|dates&du=&au=&carnet=&format=pdf|texte`.
- `App\Journal\Service\JournalExporter` : notes de la personne seulement (`ReflectionNote`, pas les notes de revue des
  objectifs), de la plus ancienne à la plus récente, groupées par mois, avec type (`ReflectionType::label()`, mêmes mots
  que la page), carnet, passage biblique (lot 2 de la Bible) et lieu. Un carnet d'un autre compte est ignoré.
- **Texte** (`.txt`, UTF-8 avec BOM, fins de ligne Windows : s'ouvre partout) : ouvert à tous, 5 000 notes au plus.
- **PDF** (`templates/journal/export.pdf.twig`, `PdfFactory`) : suit la règle des autres PDF (Entitlements `pdf`,
  « Export PDF » dans la configuration ; réservé au PRO : décision du fondateur, 01/12/2026) ; 600 notes au plus (au-delà : message, période plus courte ou texte).
- Fichiers `no-store` ; tests `tests/Journal/JournalExportTest.php`.
