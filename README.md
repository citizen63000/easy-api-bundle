# easy-api-bundle

Symfony bundle to easily make an API, inspired by the work of [DarwinOnLine](https://github.com/DarwinOnLine).

## Related bundles

This bundle is part of the `easy-api` family:

| Bundle | Purpose | Doc |
|--------|---------|-----|
| `citizen63000/easy-api-core` | Core utilities (form serialization, entity config introspection, string/file helpers, `ApiProblem`, abstract command) | [github.com/citizen63000/easy-api-core](https://github.com/citizen63000/easy-api-core) |
| `citizen63000/easy-api-bundle` (this one) | CRUD controllers, base entities, filters, JWT listeners, media upload, API doc attributes | this README |
| `citizen63000/easy-api-maker` | Code generator (`api:make:entity`, `api:make:crud`, `api:make:form`, `api:make:repository`, `api:make:ti`) | [github.com/citizen63000/easy-api-maker](https://github.com/citizen63000/easy-api-maker) |
| `citizen63000/easy-api-tests` | Ready-to-use functional test framework for the CRUD controllers (traits `CreateTestTrait`, `GetTestTrait`, ... extending `EasyApiTests\Core\AbstractApiTestCase`) | [github.com/citizen63000/easy-api-tests](https://github.com/citizen63000/easy-api-tests) |

## Installation

```bash
composer require citizen63000/easy-api-bundle
```

Register the bundle in `config/bundles.php`:

```php
return [
    // ... other bundles
    EasyApiBundle\EasyApiBundle::class => ['all' => true],
];
```

## Configuration

Everything is optional except `user_class`. Create `config/packages/easy_api.yaml`:

```yaml
easy_api:
  authentication: true                                    # enable JWT authentication listeners (default: true)
  user_class: App\Entity\User\User                        # REQUIRED: your user entity class
  user_tracking:
    enable: false                                         # track user connections (default: false)
    connection_history_class: App\Entity\User\ConnectionHistory  # required if enable: true
  traits:                                                 # trait classes used by the CRUD controller traits (overridable)
    crud: 'EasyApiBundle\Util\Controller\CrudControllerTrait'
    crud_get: 'EasyApiBundle\Util\Controller\CrudGetControllerTrait'
    crud_list: 'EasyApiBundle\Util\Controller\CrudFilteredListControllerTrait'
    crud_create: 'EasyApiBundle\Util\Controller\CrudCreateControllerTrait'
    crud_update: 'EasyApiBundle\Util\Controller\CrudUpdateControllerTrait'
    crud_delete: 'EasyApiBundle\Util\Controller\CrudDeleteControllerTrait'
    crud_describeform: 'EasyApiBundle\Util\Controller\CrudDescribeFormControllerTrait'
```

The resolved values are exposed as container parameters under the `easy_api.*` prefix (e.g. `easy_api.user_class`).

## CRUD controllers

Extend `EasyApiBundle\Controller\AbstractApiController` (itself extending FOSRest's `AbstractFOSRestController`), declare the constants and use the CRUD trait:

```php
use EasyApiBundle\Util\Controller\CrudControllerTrait;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/my-entity', name: 'my_entity')]
class MyEntityController extends AbstractApiController
{
    use CrudControllerTrait;

    public const string entityClass = MyEntity::class;
    public const string entityCreateTypeClass = MyEntityType::class;
    public const string entityUpdateTypeClass = MyEntityType::class;
    public const array serializationGroups = ['my_entity_full'];
    public const array listSerializationGroups = ['my_entity_light'];
    public const array filterFields = [];        // fields accepted as query-string filters on the list endpoint
    public const array filterSortFields = [];    // fields allowed for sorting on the list endpoint
}
```

### CRUD routes

The route name prefix is the controller's route `name`; each action appends a suffix:

| Route name | Path | Method | Trait |
|------------|------|--------|-------|
| `{name}_list` | `/` | GET | `CrudFilteredListControllerTrait` |
| `{name}_create` | `/` | POST | `CrudCreateControllerTrait` |
| `{name}_get` | `/{id}` | GET | `CrudGetControllerTrait` |
| `{name}_update` | `/{id}` | PUT | `CrudUpdateControllerTrait` |
| `{name}_delete` | `/{id}` | DELETE | `CrudDeleteControllerTrait` |
| `{name}_clone` | `/clone/{id}` | POST | `CrudCloneControllerTrait` |
| `{name}_download` | `/{id}/download` | GET | `CrudDownloadControllerTrait` |
| `{name}_describe_form` | `/describeForm` | GET | `CrudDescribeFormControllerTrait` |

These route names are the `baseRouteName` used by **easy-api-tests** (`{baseRouteName}_get`, `_list`, `_create`, ...).

### CRUD routing

```yaml
api_my_entity:
  resource: "App/Controller/MyEntityController.php"
  type: attribute
```

### Filtered list

- `filterFields`: entity fields accepted as filters in the query string of the list endpoint. The generic `FilterModel` supports them without declared properties, including derived form fields and `null` values.
- `filterSortFields`: fields allowed for sorting, via the `sort` query parameter in the format `?sort=updatedAt:desc` (several sorts comma-separated, e.g. `?sort=updatedAt:desc,createdAt:asc`). Sort validation is done by `Validator\Filter\SortConstraint`.
- Pagination via `page` / `limit` query parameters.
- The query is built by the `filterService` (default `EasyApiBundle\Services\ListFilter`, overridable per controller, returns a `Model\FilterResult`).
- A dedicated `*FilterModel` is only needed to customize accessors, typing, or business logic. It can be declared via `entityFilterModelClass`; its constructor receives the resolved `filterFields` array. The default generic model is `EasyApiBundle\Form\Model\FilterModel`.

## Base entities

- `EasyApiBundle\Entity\AbstractBaseEntity`: mapped superclass with `id`, `createdAt`, `updatedAt` (timestampable) and a `clone()` that resets them.
- `EasyApiBundle\Entity\AbstractBaseUniqueEntity`: extends the above with a `uuid` (ramsey/uuid, generated on construct) — use it when the API must expose a UUID.
- `EasyApiBundle\Entity\AbstractBaseReferential`: base class for referential entities.
- `EasyApiBundle\Entity\MagicGettersSettersTrait`: magic getters/setters.
- `EasyApiBundle\Entity\User\AbstractUser` (`ROLE_USER`, `ROLE_ADMIN`, `ROLE_SUPER_ADMIN`, `isAdmin()`, `isSuperAdmin()`) and `AbstractConnectionHistory` for user tracking.
- `EasyApiBundle\Entity\MediaUploader\AbstractMedia` / `AbstractPublicMedia` / `AbstractPrivateMedia` (+ `MediaContainerInterface`) for file upload fields (with VichUploaderBundle), handled by `Services\MediaUploader\FileManager` and the `EventListener\FileManagerListener`.
- `EasyApiBundle\Entity\MediaUploader\FileManagerAwareInterface`: implemented by `AbstractMedia` and available to custom entities that must receive the `FileManager` during Doctrine `postLoad`.

Entities use Symfony serialization groups (`#[Groups([...])]`).

### Web URL media downloads

`FileManager::createFromWebUrl()` accepts only HTTPS URLs containing a filename, without credentials or raw control characters. Redirects and non-public IPv4/IPv6 destinations are refused, DNS resolution is pinned to the validated address for the request, and HTTP downloads have a 10-second overall deadline. The media class must declare at least one exact allowed MIME type in `static $mimeTypes`. Its `static $maxsize` uses the same formats as Symfony's `File` constraint (`K`/`M`/`G` decimal and `Ki`/`Mi`/`Gi` binary), and defaults to 10 MiB. The temporary file is removed on failure and when the returned uploaded file is destroyed.

## Forms

- `EasyApiBundle\Form\Type\AbstractApiType`: base form type (extends the core one) with conditional validation groups.
- `EasyApiBundle\Form\Type\FilterType` / `AbstractFilterType` and `Form\Model\FilterModel` for the filtered list.
- `EasyApiBundle\Form\Serializer\FormErrorsSerializer`: serializes form errors into the API error format.

### Form options for frontend apps

You can specify some options in the `attr` field of form fields:

- `group`: to group fields
- `discriminator`
- any other option you want to pass to the frontend

The form structure is exposed to the frontend through the `describe_form` endpoint, serialized by `EasyApiCore\Util\Forms\FormSerializer` (see easy-api-core).

## API-DOC attributes

You can use all attributes of the Nelmio ApiDocBundle. Class constants can be used directly.

In the Nelmio model attribute:

```php
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

#[OA\Response(
    response: 200,
    description: 'Successful operation',
    content: new Model(
        type: self::entityClass,
        groups: self::serializationGroups
    )
)]
public function getAction(Request $request) { ... }
```

And in the bundle's own attributes, which generate the api-doc of form fields as GET parameters:

```php
use EasyApiBundle\Annotation\GetFormParameter;
use EasyApiBundle\Annotation\GetFormFilterParameter;

#[GetFormParameter(type: self::entityCreateTypeClass)]
#[GetFormFilterParameter(
    type: self::entityFilterTypeClass,
    entityClass: self::entityClass,
    fields: self::filterFields,
    sortFields: self::filterSortFields
)]
public function listAction(Request $request) { ... }
```

## Other components

- **Controllers**: `AbstractApiController` (constants `entityClass`, `entityCreateTypeClass`, `entityUpdateTypeClass`, `serializationGroups`, `listSerializationGroups`, `filterFields`, `filterSortFields`, `entityFilterModelClass`, `entityFilterTypeClass`, `filterService`, `defaultFilterSort`, `useSerializerCache`; helpers `getEntityOfRequest()`, `serializeForm()`, `serializeEntity()`...), `User\UserManagementController`.
- **Event listeners**: `ApiExceptionSubscriber`, `JWTAuthenticatedListener`, `JWTFailureListener` (JWT via lexik/jwt-authentication-bundle), `FileManagerListener`.
- **Services**: `EntitySerializer` (serialization with optional cache, `useSerializerCache`), `ListFilter`, `MediaUploader\FileManager`, `User\Tracking`, `User\UserProvider` / `UsernameEmailProvider`, `ApiDoc\*RouteDescriber` for the form attributes.

`AbstractService` subclasses and `AbstractApiController` use PSR-11 service locators and compose `EasyApiCore\Util\DoctrineTrait` for validated Doctrine access. `AbstractService` also composes `EasyApiCore\Util\ParameterTrait`; controllers use Symfony's inherited parameter helper. With PSR-11 locators, parameters are read through `parameter_bag`. Declare additional dependencies in `getSubscribedServices()` and merge `parent::getSubscribedServices()` in overrides. Container-only calls such as `$this->container->getParameter()` or `$this->container->get($id, $behavior)` must be replaced by the class helpers; `IGNORE_ON_UNINITIALIZED_REFERENCE` is not supported because locators do not expose initialization state.

- **Serializer**: `AbstractObjectSerializer`, `PublicMediaSerializer`, `PrivateMediaSerializer`.
- **Exception**: `Exception\ApiProblemException` with `Util\ApiProblem` (RFC 7807 style error responses).
- **Util**: `AbstractRepository`. Deprecated wrappers have been removed; use the corresponding `easy-api-core` utilities directly.

## Testing

Use the companion bundle **citizen63000/easy-api-tests** to test these CRUD controllers: extend `EasyApiTests\Core\AbstractApiTestCase`, set `baseRouteName` to the controller route name prefix (e.g. `'my_entity'`) and use the traits `CreateTestTrait`, `GetTestTrait`, `GetListTestTrait`, `UpdateTestTrait`, `DeleteTestTrait`, `GetDescribeFormTestTrait`, `CloneTestTrait`, `DownloadTestTrait`, `AuthenticationTestTrait`.

See the [easy-api-tests README](https://github.com/citizen63000/easy-api-tests) for the full documentation (fixtures loading, `DataSent/` / `Responses/` files, custom assertions with `$additionalAssessableFunctions`).

### Custom assertion example (easy-api-tests)

```php
static::$additionalAssessableFunctions = ['assertMyAssertion'];

/**
 * @param $key The key in response
 * @param $parameter The parameter passed (optional)
 * @param $value The value in response
 */
protected static function assertMyAssertion($key, $parameter, $value): void
{
    $parameter = $parameter ?? 'John';
    $expected = "hello world $parameter";
    static::assertTrue($expected === $value, "Invalid value for {$key} field: expected {$expected}, get {$value}");
}
```

## Performance optimization

- When `useSerializerCache` is enabled, every entry is hashed by entity, format and serialization context. CRUD mutations delete all variants sharing the entity's key prefix, without invalidating other entities. Contexts containing objects, resources or closures bypass the cache. Prefix invalidation requires a Symfony Cache `AdapterInterface` pool.
- Implement `getSupportedTypes(?string $format): array` on normalizers, mapping each supported type to `true` when the result of `supportsNormalization()` can be cached (see https://symfony.com/doc/current/serializer/custom_normalizer.html).
- see https://symfony.com/doc/current/performance.html

## Compatibility

- PHP ^8.4
- Symfony ^6.4
- Doctrine ORM ^2.20
- FOSRestBundle, LexikJWTAuthenticationBundle, NelmioApiDocBundle, VichUploaderBundle (see `composer.json`)

## Support

- **Issues:** [GitHub Issues](https://github.com/citizen63000/easy-api-bundle/issues)
- **Documentation:** this README and docblocks in the code

## License

MIT License - see [LICENSE](LICENSE) file for details.
