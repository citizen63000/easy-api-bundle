# TODO — problèmes restants

État vérifié sur la branche `5.0`. Les points déjà corrigés ne sont pas répétés ici. Chaque correction fonctionnelle doit être accompagnée de son test de régression.

## Défauts fonctionnels

- [x] **Réparer `Entity/MagicGettersSettersTrait.php`** : `__get()` et `__set()` utilisent désormais `$this->$property`. Les tests vérifient la lecture et l’écriture de la propriété demandée, sans altérer une propriété littérale `property` ni créer de propriété dynamique.
- [ ] **Rendre `easy_api.authentication` effectif** : le paramètre est documenté comme activant/désactivant les listeners JWT, mais les listeners de `Resources/config/services.yml` sont toujours enregistrés, même lorsque la valeur est `false`.
- [ ] **Corriger la configuration `easy_api.traits.*`** : ces paramètres sont documentés comme surchargeables mais ne sont consommés nulle part dans le bundle ou `easy-api-core`. Les rendre effectifs ou retirer la configuration trompeuse.
- [x] **Corriger la valeur par défaut `traits.crud_list`** : la configuration et l’exemple du README référencent désormais `CrudFilteredListControllerTrait`. Le test vérifie la valeur par défaut et son existence avec `trait_exists()`.
- [ ] **Corriger `MediaUploaderDirectoryNamer`** : lorsqu’un `directoryName` est configuré, le résultat de `evalPath($pathParameter, $object)` est ignoré et c’est ensuite `directoryValue` qui est retourné.
- [ ] **Corriger le nommage par défaut dans `MediaUploaderFileNamer`** : la branche qui instancie directement `OrignameNamer` ne fournit pas le `Transliterator` obligatoire avec la version Vich installée. Remplacer aussi la détection des namers Vich par le préfixe textuel `Vich` par un contrôle de type plus fiable.
- [x] **Corriger les getters statiques de `AbstractMedia`** : `isImage()`, `getMinWidth()`, `getMinHeight()`, `getMaxWidth()`, `getMaxHeight()`, `getMinRatio()` et `getMaxRatio()` utilisent désormais `static::$...`. Une fixture qui redéclare les sept propriétés vérifie que les valeurs de l’entité fille sont bien retournées.
- [x] **Corriger `UserManagementController::getMe()`** : `serializationAttributes` est passé directement comme liste d’attributs à `renderEntityResponse()`, qui ajoute lui-même la clé de contexte. Le test vérifie le contexte exact et le JSON produit avec le vrai serializer, sans imbrication `attributes`.
- [ ] **Traiter les doublons dans `UsernameEmailProvider`** : `NonUniqueResultException` est interceptée et transformée en utilisateur introuvable. Une collision username/email est ainsi masquée au lieu d’être signalée ou résolue explicitement.
- [ ] **Ne pas masquer les échecs de persistance dans `Tracking::logConnection()`** : tous les `\Exception` sont journalisés puis ignorés, et l’historique est retourné comme s’il avait été persisté. Définir le comportement d’erreur attendu et le tester.
- [ ] **Conserver les en-têtes HTTP dans `ApiExceptionSubscriber`** : les en-têtes de `HttpException`, y compris ceux portés par `ApiProblemException` (`Allow`, `WWW-Authenticate`, `Retry-After`, en-têtes personnalisés), ne sont pas recopiés dans la `JsonResponse`.
- [ ] **Aligner l’appel à `ListFilter::countResults()`** : `filter()` passe quatre arguments alors que la méthode n’en déclare que trois. Corriger la signature ou l’appel et vérifier le comptage avec pagination.
- [x] **Sécuriser `FileManager::createFromWebUrl()`** : `WebUrlFetcher` impose HTTPS, refuse les identifiants, redirections et adresses non publiques, épingle le DNS/TLS, limite la taille et impose une deadline HTTP de 10 secondes. `FileManager` applique les MIME exacts et le `maxsize` Symfony (10 Mio par défaut), et `TemporaryUploadedFile` nettoie les échecs et les fichiers après usage sans supprimer un fichier déjà déplacé. Les tests couvrent SSRF, DNS, TLS/Host, erreurs HTTP/transport, timeouts, limites, MIME et cycle de vie temporaire.

## Mapping, documentation et cache

- [x] **Migrer les annotations Gedmo restantes en attributs** : `AbstractBaseEntity`, `BaseEntityTrait` et `AbstractConnectionHistory` utilisent désormais `#[Gedmo\Timestampable]`. Leur comportement est testé avec StofDoctrineExtensionsBundle, sans initialisation manuelle des dates dans les fixtures.
- [x] **Migrer la documentation de `CrudDownloadControllerTrait`** : les réponses OpenAPI sont converties en attributs `OpenApi\Attributes` et leur présence est vérifiée dans le JSON Nelmio.
- [x] **Compléter les paramètres OpenAPI des formulaires** : les schémas sont rétablis dans `GetFormParameterRouteDescriber`, avec les dates mappées en `type: string` et `format: date`/`date-time`.
- [x] **Ne pas ignorer silencieusement les échecs d’invalidation du cache** : un résultat `false` de `AdapterInterface::clear()` lève une `RuntimeException` dans `EntitySerializer`, et `AbstractApiController::clearSerializerCache()` propage les exceptions. Les deux comportements sont testés.

## Dette technique et dépendances

- [ ] **Nettoyer les anciennes API utilisateur** : `AbstractUser::getPassword()` et `getSalt()` sont des placeholders vides avec un type de retour `string`, donc peuvent provoquer une `TypeError`. `UserProvider::loadUserByUsername()` reste également déprécié. Implémenter les contrats nécessaires ou retirer ces API lors de la prochaine version majeure.
- [x] **Terminer la refactorisation de `AbstractService`** : l’injection utilise désormais un locator PSR-11 via `ServiceSubscriberInterface`, les paramètres passent par `parameter_bag`, `cache.app` est souscrit explicitement et `CoreUtilsTrait` conserve ses utilitaires partagés avec un contrat `getContainer()` typé PSR-11. `DoctrineTrait` est composé dans les services et contrôleurs, et `ParameterTrait` dans `AbstractService`, qui délègue ainsi la lecture des paramètres au core. Les tests unitaires et fonctionnels vérifient les locators, les services résolus et les comportements de référence invalide.
- [x] **Typer le contrat de `FileManagerListener`** : `FileManagerAwareInterface` déclare `setFileManager()`, `AbstractMedia` l’implémente et le listener utilise désormais un `instanceof`. Les tests vérifient l’injection, le refus des objets sans contrat et celui d’un setter présent sans implémenter l’interface.
- [x] **Retirer `sensio/framework-extra-bundle` et `doctrine/annotations`** : la dépendance directe inutilisée et la dépendance transitive devenue inutile ont été supprimées avec Composer après la migration des mappings en attributs.
- [ ] **Retirer ou remplacer les dépendances abandonnées restantes** : `doctrine/common` est encore une dépendance directe sans usage trouvé dans le bundle et `doctrine/cache` reste présente transitivement. Réévaluer leur suppression séparément.
- [x] **Synchroniser le README avec le code** : la section Compatibility aligne Doctrine ORM sur `^2.20`, et la section Performance recommande `getSupportedTypes(?string $format): array` avec le caractère cacheable de `supportsNormalization()` au lieu de l’interface dépréciée `CacheableSupportsMethodInterface`.
- [x] **Régénérer le `composer.lock` local** : le lock a été régénéré lors de la suppression des dépendances et `composer validate --no-check-publish` confirme sa synchronisation avec `composer.json`. Il reste ignoré par Git dans ce projet.

## Tests restant à ajouter

- [x] **Couvrir les scénarios firewall/JWT avec un vrai kernel** : un environnement fonctionnel dédié vérifie l’authentification par jeton valide, les jetons absent/invalide/expiré et le refus d’accès par rôle, avec les réponses HTTP et codes d’erreur associés.
- [x] **Ajouter des parcours métier complets dans une application hôte ou `easy-api-tests`** : le kernel fonctionnel couvre désormais des parcours authentifiés CRUD Article et upload base64/téléchargement/suppression Vich, avec validation des formulaires, de la base SQLite et du filesystem.
- [ ] **Compléter la couverture des méthodes encore partiellement testées** : les branches saines prioritaires sont couvertes, avec 100 % de lignes pour `AbstractApiController`, `AbstractMedia`, `FilterModel`, `AbstractService`, `FileManager` et `TemporaryUploadedFile`. Restent les tests de régression des défauts listés plus haut — répertoire configuré et namers défectueux — à ajouter avec leurs corrections séparées.
