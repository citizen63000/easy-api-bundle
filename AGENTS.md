# AGENTS.md — Easy API Bundle

Instructions pour les contributeurs et agents IA travaillant sur **citizen63000/easy-api-bundle**.

## Identité du projet

Pour la présentation du bundle, les packages associés et les compatibilités, voir le [README](README.md), notamment les sections [Related bundles](README.md#related-bundles) et [Compatibility](README.md#compatibility). Les versions exactes des dépendances sont dans `composer.json`.

Ce fichier décrit uniquement `easy-api-bundle`. Les anciennes références à `easy-api-core`, à son namespace `EasyApiCore\` et à ses 220 tests ne s'appliquent pas ici.

## Structure utile

Pour le rôle et l'utilisation des composants, voir les sections [CRUD controllers](README.md#crud-controllers), [Base entities](README.md#base-entities), [Forms](README.md#forms), [API-DOC attributes](README.md#api-doc-attributes) et [Other components](README.md#other-components) du README.

Les tests unitaires, fonctionnels et leurs fixtures sont dans `tests/`. Les fichiers de développement (`.gitattributes`, `composer.json`, `phpunit.xml.dist`, `docker-compose.yml`, `Dockerfile` et `Makefile`) sont à la racine du dépôt.

## Distribution Composer

Le fichier `.gitattributes` marque les tests, la configuration PHPUnit, Docker et les autres fichiers réservés au développement avec `export-ignore`. Ils restent disponibles dans le dépôt pour les contributeurs, mais sont exclus des archives de distribution utilisées par les applications qui installent le bundle.

Ne pas retirer ces exclusions lors de l'ajout de fichiers de développement. Le code du bundle, `Resources/`, `composer.json`, `README.md` et `LICENSE` doivent rester dans l'archive. Vérifier le contenu avec `git archive --worktree-attributes --format=tar HEAD | tar -tf -` après toute modification de `.gitattributes`.

## Environnement de développement

Prérequis : Docker avec le plugin Compose. PHP et Composer sur l'hôte ne sont pas nécessaires si le conteneur est utilisé.

```bash
docker compose up -d --build
docker compose exec -T app composer install
```

Le répertoire du projet est monté dans `/app` et le `working_dir` du service `app` est déjà `/app`.

## Tests

### État mesuré

- **54 fichiers de test**, **351 tests**, **1242 assertions**, aucun test skippé.
- **75 fichiers PHP** dans `tests/` (tests et fixtures, hors `tests/Functional/var/`) passent `php -l`.
- Dernier rapport `--coverage-text` avec la configuration actuelle :
  - classes : **92,73 %** (51/55) ;
  - méthodes : **97,92 %** (330/337) ;
  - lignes : **98,39 %** (1282/1303).

Mettre à jour ces chiffres lorsque la suite ou le périmètre de couverture change.

### Exécuter les tests

```bash
# Commande recommandée
make test

# Équivalent direct
docker compose exec -T app ./vendor/bin/phpunit --configuration phpunit.xml.dist

# Tests fonctionnels uniquement
docker compose exec -T app ./vendor/bin/phpunit --configuration phpunit.xml.dist tests/Functional

# Via le script Composer
docker compose exec -T app composer test

# Un seul fichier
docker compose exec -T app ./vendor/bin/phpunit --configuration phpunit.xml.dist tests/Util/AbstractRepositoryTest.php

# Filtrer une méthode
docker compose exec -T app ./vendor/bin/phpunit --configuration phpunit.xml.dist --filter testMethodName
```

### Couverture

Xdebug est installé dans le conteneur avec le mode `coverage`.

```bash
make test-coverage
make test-coverage-html

# Équivalent direct pour le rapport texte
docker compose exec -T -e XDEBUG_MODE=coverage app \
  ./vendor/bin/phpunit --configuration phpunit.xml.dist --coverage-text
```

Le rapport HTML est écrit dans `coverage/index.html`, répertoire ignoré par Git.

La configuration utilise `processUncoveredFiles=true`. Le wrapper sans comportement propre `Util/ApiProblem.php` est exclu explicitement dans `phpunit.xml.dist` ; les autres fichiers source sont inclus dans les métriques.

### Dépréciations

`phpunit.xml.dist` définit `SYMFONY_DEPRECATIONS_HELPER=strict` par défaut. Les paramètres nullable doivent être déclarés explicitement, par exemple `?int $page = null`. Le lint complet, PHPUnit et la couverture passent sans dépréciation PHP 8.4 ; toute nouvelle notice fait échouer la validation. La variable d'environnement peut être remplacée temporairement pour diagnostiquer des dépendances.

En développement, `symfony/property-info` et `symfony/var-exporter` sont alignés sur Symfony 6.4 dans `require-dev` pour rester compatibles avec Doctrine ORM 2 et ce mode strict. `symfony/security-core` et `symfony/security-http` sont également alignés sur 6.4.53 pour exécuter les scénarios firewall sans dépréciations avec SecurityBundle 6.4 et Lexik 3.2.

## Écrire et faire évoluer les tests

1. Créer `tests/<Chemin>/<Classe>Test.php`.
2. Étendre `PHPUnit\Framework\TestCase`.
3. Utiliser le namespace `EasyApiBundle\Tests\<Chemin>` ; l'autoload-dev est configuré dans `composer.json`.
4. Placer les fixtures réutilisables dans `tests/Fixtures/` avec le namespace correspondant.
5. Exécuter le nouveau fichier, puis `make test`.

Conventions :

- Un test vérifie un comportement précis et possède des assertions explicites.
- Les tests unitaires sont indépendants et ne nécessitent ni base de données ni kernel Symfony complet.
- Les tests fonctionnels dans `tests/Functional/` utilisent le kernel dédié et SQLite en mémoire.
- Utiliser de vrais composants Symfony lorsque cela simplifie le test (`Processor`, `ContainerBuilder` non compilé, formulaires, validateur, `ArrayAdapter`).
- Dans les tests unitaires, mocker les collaborateurs externes (Doctrine, storage Vich, router, serializer, logger, token).
- Pour une classe abstraite ou un trait, créer une petite classe concrète de test ou utiliser une fixture.
- Lire les constructeurs et interfaces dans `vendor/` avant de créer une doublure, notamment pour les événements Lexik/Doctrine et les namers Vich.
- Ne pas dupliquer les tests de `easy-api-core` pour les wrappers dépréciés qui n'ajoutent aucun comportement.
- Ne pas transformer un défaut connu en contrat souhaité simplement pour obtenir un test vert. Le corriger séparément ou documenter un skip explicite.

### Tests fonctionnels

`tests/Functional/App/Kernel.php` démarre un vrai kernel Symfony avec Doctrine, VichUploaderBundle, FOSRestBundle et NelmioApiDocBundle. Les mappings utilisent les attributs, la persistance utilise SQLite en mémoire et les uploads sont écrits dans `tests/Functional/var/uploads/`.

Les tests étendent `FunctionalTestCase` : `createSchema()` crée le schéma Doctrine lorsque nécessaire et `handleRequest()` appelle le kernel HTTP directement, sans BrowserKit. Les caches, logs et uploads générés dans `tests/Functional/var/` sont ignorés par Git et supprimés par `make clean`.

### Périmètre actuel

La suite couvre notamment :

- configuration DI et paramètres `easy_api.*` ;
- entités de base, UUID, rôles utilisateur, historiques et médias ;
- modèles de filtres et validation des tris ;
- contrôleur API et orchestration des traits CRUD ;
- erreurs de formulaires et plusieurs types de formulaires ;
- cache de sérialisation et normalizers de médias ;
- namers et streaming de fichiers ;
- téléchargements HTTPS avec protection SSRF, limites de taille/MIME, timeouts et nettoyage des fichiers temporaires ;
- exceptions API et listeners JWT/Doctrine ;
- persistance et rechargement Doctrine avec de vrais mappings d'attributs ;
- upload Vich sur le filesystem, injection de `FileManager` et sérialisation du média ;
- routes CRUD authentifiées et documentation Nelmio avec les paramètres de formulaire ;
- firewall/JWT avec un vrai kernel : jeton valide, absent, invalide, expiré et refus de rôle ;
- workflows HTTP complets CRUD Article et upload base64/téléchargement/suppression Vich ;
- branches d’erreur du contrôleur, des filtres, du streaming et des namers.

Les tests de régression liés aux défauts fonctionnels documentés restent à ajouter avec leurs corrections séparées.

## Conventions du bundle

- Autoload PSR-4 : `EasyApiBundle\` vers la racine du dépôt.
- Conserver le style du fichier modifié et des types de retour explicites pour le nouveau code.
- Vérifier les versions réelles dans `composer.json` et `vendor/` avant d'utiliser une API Doctrine, Symfony ou Vich.
- Ne pas modifier le `Dockerfile` pour une tâche limitée aux tests.
- La configuration PHP-CS-Fixer est dans `.php-cs-fixer.php`. Utiliser `make clean-code` pour corriger le style et `docker compose exec -T app ./vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --dry-run --diff` pour vérifier sans modifier.

## Configuration du bundle

Pour la configuration `easy_api`, les traits CRUD et les paramètres `easy_api.*`, voir la section [Configuration](README.md#configuration) du README et `DependencyInjection/Configuration.php`.

## Limites et défauts connus

Ces points sont documentés pour éviter de les confondre avec des comportements validés :

- La valeur par défaut `traits.crud_list` référence `CrudListControllerTrait`, absent du projet ; le trait présent est `CrudFilteredListControllerTrait`.
- Des défauts métier existants n'ont pas été corrigés lors de la mise en place des tests, notamment le paramètre de répertoire ignoré dans `MediaUploaderDirectoryNamer` et l'appel à `ListFilter::countResults()` avec un argument supplémentaire.
- `UserManagementController::getMe()` imbrique le contexte `attributes` dans la sérialisation ; ce défaut doit être corrigé séparément avec un test de régression.

Toute correction de ces défauts doit faire l'objet d'un changement distinct avec ses tests de régression.

## Contribution

- La branche constatée au démarrage est `master`.
- Utiliser des messages de commit clairs et des changements limités au sujet.
- Exécuter `make test` avant de soumettre une modification.
- Pour une nouvelle fonctionnalité, ajouter ou adapter les tests unitaires ou fonctionnels appropriés dans le même changement.
- Ne pas publier de version, déployer ou modifier une configuration de production sans autorisation explicite.

## Ressources

- PHPUnit : https://phpunit.readthedocs.io/
- Symfony : https://symfony.com/doc/6.4/index.html
- Doctrine ORM : https://www.doctrine-project.org/projects/orm.html
