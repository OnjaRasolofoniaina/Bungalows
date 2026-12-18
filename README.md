# Bungalows de Nosy Be

Projet du TP Flight PHP : validation des demandes, disponibilité et calcul complet des devis jusqu’à R12. Les exigences sont décrites dans `tp-etudiant.md`.

## Démarrage

```bash
composer install
php -S localhost:8000 -t public    # puis ouvrir http://localhost:8000
```

La base SQLite `data/bungalows.sqlite` est créée au premier appel à partir de `schema.sql` et `seed.sql`.
Pour repartir de zéro, supprimer ce fichier.

## Contenu

| Fichier | Rôle |
|---|---|
| `public/index.php` | Page d'accueil et route de devis `POST /devis` |
| `app/views/accueil.php` | Formulaire, résultats des devis et réservations de démonstration |
| `src/Base.php` | Connexion SQLite |
| `src/Dates.php` | Validation et manipulation des dates |
| `src/Validator.php` | Contrôles de demande R1, R3 et R4 |
| `src/Disponibilite.php` | Contrôle de disponibilité R2 |
| `src/Devis.php`, `src/CalculTarif.php` | Séjour minimum, prix des nuits et calcul R5 à R12 |
| `schema.sql`, `seed.sql` | Tables et données de démonstration |
| `tests/` | Tests de disponibilité, validation et tarification |
| `NOTES.md` | Notes du binôme, à compléter |
| `journal/modele-journal.md` | Modèle du journal de bord individuel : à copier en `journal/journal-ETU<numéro>.md` |
| `journal/modele-journal-ia.md` | Modèle du journal d'usage de l'IA individuel : à copier en `journal/journal-ia-ETU<numéro>.md` |

Lancer les tests avec `php tests/test-disponibilite.php`, `php tests/test-calcul-tarif.php` et `php tests/test-devis.php`.

## Dépôt public

Le projet est hébergé sur un dépôt public (GitHub ou GitLab.com), un par binôme. Le dossier `journal/` y est envoyé avec le code, un journal par personne : poussez après chaque commit (`git push`), étiquettes comprises (`git push --tags`). La marche à suivre est dans `tp-etudiant.md`, section 1.3.
