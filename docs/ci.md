# Intégration continue

Depuis le 22 novembre 2026, la CI s'exécute sur GitHub-hosted Ubuntu 24.04 avec PHP 8.4 et Composer. Les runners privés sont réservés à Packages et Recipes. Le workflow active les tests PHP et PHPUnit ; les crash-tests restent des validations distinctes.

### Visibilité des tests ignorés

La CI affiche les raisons des tests PHPUnit ignorés avec `--display-skipped` (directement ou via le script Composer QA). Un test ignoré ne devient pas bloquant pour autant : les motifs sont examinés pour distinguer prérequis absents et couverture manquante.

## Publication (GitHub-hosted)

Le workflow de publication utilise Ubuntu 24.04 et PHP 8.4. Il valide les tags et crée les GitHub Releases. Aucune publication de test n'a été effectuée pendant la migration.


## Audit des dépendances

Après résolution et installation Composer, `composer audit --locked` doit réussir sans exception dans la CI et dans la validation des releases qui installent les dépendances. PHPUnit doit être au minimum en 13.4.4. Un audit vert ne remplace ni les tests ni le CT.

## CI and dependency maintenance (2026-11-29)

Pushes to `dev` and `main`, pull requests targeting either branch (opened, synchronize, reopened), and manual dispatch run the existing QA. Feature-branch pushes no longer duplicate PR checks; superseded executions of the same ref are cancelled. A dev-to-main promotion may intentionally validate both the dev commit and the PR merge ref. Release, deployment and runner responsibilities are unchanged.

Dependabot configuration targets `dev` for weekly grouped version updates. Major upgrades require an explicit compatibility review; SymSvel's own package versions are maintained by the coordinated release process, not Dependabot. No automatic merge. The config becomes active on the default branch; confirm group acceptance and first run after promotion. Security updates use the default branch and are not constrained by the version-update PR limit. Coordinate bot PRs with the one-open-PR-per-repository rule; never close a security update merely to satisfy that rule. CI and local CT remain distinct gates.

FR : les tests du subscriber de maintenance couvrent les enveloppes, Auth à plat, la sonde, les 503, les grands nombres, le corps vide, les documents et flux inchangés, l'absence d'état et les sous-requêtes. Le contrat HTTP avec Settings/Back doit également être qualifié.

EN: maintenance subscriber tests cover envelopes, flat Auth payloads, health, 503, large numbers, empty bodies, unchanged documents and streams, absent state and subrequests. Joint Settings/Back HTTP qualification is also required.
