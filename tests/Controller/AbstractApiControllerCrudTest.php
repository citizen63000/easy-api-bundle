<?php

namespace EasyApiBundle\Tests\Controller;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectManager;
use Doctrine\Persistence\ObjectRepository;
use EasyApiBundle\Controller\AbstractApiController;
use EasyApiBundle\Entity\MediaUploader\AbstractMedia;
use EasyApiBundle\Exception\ApiProblemException;
use EasyApiBundle\Form\Model\FilterModel;
use EasyApiBundle\Form\Serializer\FormErrorsSerializer;
use EasyApiBundle\Form\Type\FilterType;
use EasyApiBundle\Model\FilterResult;
use EasyApiBundle\Services\EntitySerializer;
use EasyApiBundle\Services\MediaUploader\FileManager;
use EasyApiBundle\Tests\Fixtures\Entity\TestEntity;
use EasyApiBundle\Tests\Fixtures\Media\TestMedia;
use EasyApiCore\Util\Forms\SerializedForm;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Form;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Router;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\SerializerInterface;

class AbstractApiControllerCrudTest extends TestCase
{
    protected function tearDown(): void
    {
        CrudTestableApiController::resetRoles();
    }

    public function testListAndGetActionsUseSerializer(): void
    {
        $entities = [new \stdClass()];
        $repository = $this->createMock(ObjectRepository::class);
        $repository->expects(self::once())->method('findAll')->willReturn($entities);
        $repository->expects(self::once())->method('findBy')->with([], ['rank' => 'ASC'])->willReturn($entities);
        $repository->expects(self::once())->method('find')->with(1)->willReturn($entities[0]);
        $registry = $this->createMock(Registry::class);
        $registry->method('getRepository')->willReturn($repository);
        $contexts = [];
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(self::exactly(3))
            ->method('serialize')
            ->willReturnCallback(static function (mixed $data, string $format, array $context) use (&$contexts): string {
                $contexts[] = $context;

                return '[]';
            });
        $controller = $this->createController([
            'doctrine' => $registry,
            'serializer' => $serializer,
        ]);

        self::assertSame(200, $controller->list()->getStatusCode());
        self::assertSame(200, $controller->orderedList()->getStatusCode());
        self::assertSame(200, $controller->get(new Request(attributes: ['id' => 1]))->getStatusCode());
        self::assertSame([AbstractNormalizer::GROUPS => ['list']], $contexts[0]);
        self::assertSame([AbstractNormalizer::GROUPS => ['list']], $contexts[1]);
        self::assertSame([AbstractNormalizer::GROUPS => ['full']], $contexts[2]);
    }

    public function testFilteredListReturnsPaginatedResponse(): void
    {
        $form = $this->createMock(FormInterface::class);
        $form->expects(self::once())->method('submit')->with(['name' => 'john']);
        $form->method('isValid')->willReturn(true);
        $formFactory = $this->createMock(FormFactoryInterface::class);
        $formFactory->expects(self::once())
            ->method('create')
            ->with(
                FilterType::class,
                self::isInstanceOf(FilterModel::class),
                self::callback(static fn (array $options): bool => 'GET' === $options['method']
                    && TestEntity::class === $options['entityClass']
                    && [] === $options['fields']
                    && [] === $options['sortFields'])
            )
            ->willReturn($form);
        $result = new FilterResult();
        $result->setResults([['id' => 1]]);
        $result->setNbResults(1);
        $filter = new FakeListFilter();
        $filter->result = $result;
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->method('serialize')->willReturn('[{"id":1}]');
        $controller = $this->createController([
            'form.factory' => $formFactory,
            FakeListFilter::class => $filter,
            'serializer' => $serializer,
        ]);

        $response = $controller->filteredList(new Request(query: ['name' => 'john']));

        self::assertSame('[{"id":1}]', $response->getContent());
        self::assertSame('1', $response->headers->get('X-Total-Results'));
        self::assertSame([[ $form, TestEntity::class ]], $filter->calls);
    }

    public function testInvalidFilteredFormThrowsApiProblem(): void
    {
        $form = $this->createMock(Form::class);
        $form->method('isValid')->willReturn(false);
        $formFactory = $this->createMock(FormFactoryInterface::class);
        $formFactory->method('create')->willReturn($form);
        $errorsSerializer = $this->createMock(FormErrorsSerializer::class);
        $errorsSerializer->expects(self::once())
            ->method('serializeFormErrors')
            ->with($form, true, true)
            ->willReturn(['invalid']);
        $controller = $this->createController([
            'form.factory' => $formFactory,
            FormErrorsSerializer::class => $errorsSerializer,
        ]);

        try {
            $controller->filteredList(new Request());
            self::fail('An ApiProblemException was expected.');
        } catch (ApiProblemException $exception) {
            self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getStatusCode());
            self::assertSame(['core.error.invalid'], $exception->getApiProblem()->getErrors());
        }
    }

    public function testCreateAndUpdatePersistAndSerializeEntities(): void
    {
        $created = new TestEntity();
        $updated = new TestEntity();
        $createForm = $this->createMock(FormInterface::class);
        $createForm->expects(self::once())->method('submit')->with([]);
        $createForm->method('isValid')->willReturn(true);
        $createForm->method('getData')->willReturn($created);
        $updateForm = $this->createMock(FormInterface::class);
        $updateForm->expects(self::once())->method('submit')->with([], false);
        $updateForm->method('isValid')->willReturn(true);
        $forms = [$createForm, $updateForm];
        $formArguments = [];
        $formFactory = $this->createMock(FormFactoryInterface::class);
        $formFactory->expects(self::exactly(2))
            ->method('create')
            ->willReturnCallback(static function (mixed ...$arguments) use (&$forms, &$formArguments): FormInterface {
                $formArguments[] = $arguments;

                return array_shift($forms);
            });
        $persisted = [];
        $entityManager = $this->createMock(ObjectManager::class);
        $entityManager->expects(self::exactly(2))
            ->method('persist')
            ->willReturnCallback(static function (object $entity) use (&$persisted): void {
                $persisted[] = $entity;
            });
        $entityManager->expects(self::exactly(2))->method('flush');
        $registry = $this->createMock(Registry::class);
        $registry->method('getManager')->willReturn($entityManager);
        $entitySerializer = $this->createMock(EntitySerializer::class);
        $entitySerializer->expects(self::exactly(2))->method('clearCache');
        $entitySerializer->expects(self::exactly(2))->method('serializeEntity')->willReturn('{}');
        $controller = $this->createController([
            'form.factory' => $formFactory,
            'doctrine' => $registry,
            EntitySerializer::class => $entitySerializer,
        ]);

        self::assertSame(201, $controller->create(new Request())->getStatusCode());
        self::assertSame(200, $controller->updateEntity($updated, new Request())->getStatusCode());
        self::assertSame([$created, $updated], $persisted);
        self::assertSame(CreateFormType::class, $formArguments[0][0]);
        self::assertSame(UpdateFormType::class, $formArguments[1][0]);
        self::assertSame($updated, $formArguments[1][1]);
    }

    public function testDeleteAndCloneUseEntityManagerAndCache(): void
    {
        $entity = new TestEntity();
        $entityManager = $this->createMock(ObjectManager::class);
        $entityManager->expects(self::once())->method('remove')->with($entity);
        $entityManager->expects(self::once())
            ->method('persist')
            ->with(self::callback(static fn (object $clone): bool => $clone instanceof TestEntity && $clone !== $entity));
        $entityManager->expects(self::exactly(2))->method('flush');
        $registry = $this->createMock(Registry::class);
        $registry->method('getManager')->willReturn($entityManager);
        $entitySerializer = $this->createMock(EntitySerializer::class);
        $entitySerializer->expects(self::once())->method('clearCache');
        $entitySerializer->expects(self::once())->method('serializeEntity')->willReturn('{"clone":true}');
        $controller = $this->createController([
            'doctrine' => $registry,
            EntitySerializer::class => $entitySerializer,
        ]);

        self::assertSame(204, $controller->deleteEntity($entity)->getStatusCode());
        $response = $controller->cloneEntity($entity);
        self::assertSame(201, $response->getStatusCode());
        self::assertSame('{"clone":true}', $response->getContent());
    }

    /**
     * @dataProvider filterExceptionProvider
     */
    public function testFilteredListReturnsEmptyResultWhenFilterThrows(\Throwable $exception): void
    {
        $form = $this->createMock(FormInterface::class);
        $form->expects(self::once())->method('submit')->with([]);
        $form->method('isValid')->willReturn(true);
        $formFactory = $this->createMock(FormFactoryInterface::class);
        $formFactory->method('create')->willReturn($form);
        $filter = new class ($exception) {
            public function __construct(private \Throwable $exception)
            {
            }

            public function filter(FormInterface $form, string $entityClass): FilterResult
            {
                throw $this->exception;
            }
        };
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(self::once())
            ->method('serialize')
            ->with([], 'json', [AbstractNormalizer::GROUPS => ['list']])
            ->willReturn('[]');
        $controller = $this->createController([
            'form.factory' => $formFactory,
            FakeListFilter::class => $filter,
            'serializer' => $serializer,
        ]);

        $response = $controller->filteredList(new Request());

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('[]', $response->getContent());
        self::assertSame('0', $response->headers->get('X-Total-Results'));
    }

    public static function filterExceptionProvider(): array
    {
        return [
            [new NoResultException()],
            [new NonUniqueResultException()],
        ];
    }

    public function testInvalidUpdateDoesNotPersistOrUseCache(): void
    {
        $entity = new TestEntity();
        $form = $this->createMock(Form::class);
        $form->expects(self::once())->method('submit')->with([], false);
        $form->method('isValid')->willReturn(false);
        $formFactory = $this->createMock(FormFactoryInterface::class);
        $formFactory->method('create')->willReturn($form);
        $errorsSerializer = $this->createMock(FormErrorsSerializer::class);
        $errorsSerializer->expects(self::once())
            ->method('serializeFormErrors')
            ->with($form, true, true)
            ->willReturn(['invalid']);
        $registry = $this->createMock(Registry::class);
        $registry->expects(self::never())->method('getManager');
        $entitySerializer = $this->createMock(EntitySerializer::class);
        $entitySerializer->expects(self::never())->method('clearCache');
        $entitySerializer->expects(self::never())->method('serializeEntity');
        $controller = $this->createController([
            'form.factory' => $formFactory,
            'doctrine' => $registry,
            EntitySerializer::class => $entitySerializer,
            FormErrorsSerializer::class => $errorsSerializer,
        ]);

        try {
            $controller->updateEntity($entity, new Request());
            self::fail('An ApiProblemException was expected.');
        } catch (ApiProblemException $exception) {
            self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getStatusCode());
            self::assertSame(['core.error.invalid'], $exception->getApiProblem()->getErrors());
        }
    }

    /**
     * @dataProvider deniedRoleCheckProvider
     */
    public function testRoleChecksDenyAccess(string $method): void
    {
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->expects(self::once())
            ->method('isGranted')
            ->with('ROLE_DENIED')
            ->willReturn(false);
        $controller = $this->createController(['security.authorization_checker' => $checker]);
        CrudTestableApiController::setRole('ROLE_DENIED');

        $this->expectException(AccessDeniedException::class);
        $controller->$method();
    }

    public static function deniedRoleCheckProvider(): array
    {
        return [
            ['checkCreate'],
            ['checkUpdate'],
            ['checkDelete'],
            ['checkList'],
            ['checkClone'],
            ['checkDownload'],
        ];
    }

    public function testDownloadMediaStreamsFile(): void
    {
        $media = new TestMedia();
        $media->setFilename('media.txt');
        $streamedResponse = new StreamedResponse();
        $fileManager = $this->createMock(FileManager::class);
        $fileManager->expects(self::once())->method('getFileSystemPath')->with($media)->willReturn('/tmp/media.txt');
        $fileManager->expects(self::once())
            ->method('getFileStreamedResponse')
            ->with('/tmp/media.txt', 'media.txt')
            ->willReturn($streamedResponse);
        $controller = $this->createController([FileManager::class => $fileManager]);

        self::assertSame($streamedResponse, $controller->downloadMedia($media));
    }

    public function testDescribeFormUsesRequestedTypeAndSerializesResult(): void
    {
        $names = [];
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects(self::exactly(2))
            ->method('serialize')
            ->willReturnCallback(static function (SerializedForm $data, string $format, array $context) use (&$names): string {
                $names[] = $data->getName();

                return '{}';
            });
        $controller = $this->createController([
            'form.factory' => Forms::createFormFactory(),
            'router' => $this->createMock(Router::class),
            'doctrine' => $this->createMock(Registry::class),
            'serializer' => $serializer,
        ]);

        $controller->describeForm(new Request(query: ['method' => 'POST']));
        $controller->describeForm(new Request(query: ['method' => 'GET']));

        self::assertSame(['create', 'update'], $names);
    }

    public function testGetDoctrineRejectsMissingDoctrineBundle(): void
    {
        $controller = $this->createController([]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The DoctrineBundle is not registered in your application. Try running "composer require symfony/orm-pack".');
        $controller->doctrine();
    }

    public function testRoleChecksAllowGrantedRolesAndDenyOthers(): void
    {
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->expects(self::exactly(8))
            ->method('isGranted')
            ->willReturnCallback(static fn (mixed $attribute): bool => 'ROLE_USER' === $attribute);
        $controller = $this->createController(['security.authorization_checker' => $checker]);
        CrudTestableApiController::setRole('ROLE_USER');

        $controller->checkRead();
        $controller->checkCreate();
        $controller->checkUpdate();
        $controller->checkDelete();
        $controller->checkList();
        $controller->checkClone();
        $controller->checkDownload();
        CrudTestableApiController::setReadRole('ROLE_ADMIN');

        $this->expectException(AccessDeniedException::class);
        $controller->checkRead();
    }

    private function createController(array $services): CrudTestableApiController
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturnCallback(
            static fn (string $id): bool => array_key_exists($id, $services)
        );
        $container->method('get')->willReturnCallback(static function (string $id) use ($services): mixed {
            if (!array_key_exists($id, $services)) {
                throw new \RuntimeException("Unknown service {$id}");
            }

            return $services[$id];
        });
        $controller = new CrudTestableApiController();
        $controller->setContainer($container);

        return $controller;
    }
}

class CrudTestableApiController extends AbstractApiController
{
    public const ?string entityClass = TestEntity::class;
    public const ?string entityCreateTypeClass = CreateFormType::class;
    public const ?string entityUpdateTypeClass = UpdateFormType::class;
    public const ?array serializationGroups = ['full'];
    public const ?array listSerializationGroups = ['list'];
    public const string filterService = FakeListFilter::class;
    public const bool useSerializerCache = true;

    public function list(): Response
    {
        return $this->getEntityListAction();
    }

    public function orderedList(): Response
    {
        return $this->getEntityListOrderedAction();
    }

    public function get(Request $request): Response
    {
        return $this->doGetEntity($request, $this->getEntityOfRequest($request));
    }

    public function filteredList(Request $request): Response
    {
        return $this->doGetEntityFilteredList($request);
    }

    public function create(Request $request): Response
    {
        return $this->doCreateEntity($request);
    }

    public function updateEntity(object $entity, Request $request): Response
    {
        return $this->doUpdateEntity($request, $entity);
    }

    public function deleteEntity(object $entity): Response
    {
        return $this->doDeleteEntity($entity);
    }

    public function cloneEntity(object $entity): Response
    {
        return $this->doCloneEntity($entity);
    }

    public function downloadMedia(AbstractMedia $media): Response
    {
        return $this->doDownloadMedia($media);
    }

    public function describeForm(Request $request): Response
    {
        return $this->doGetDescribeForm($request);
    }

    public function doctrine(): ?ManagerRegistry
    {
        return $this->getDoctrine();
    }

    public function checkRead(): void
    {
        $this->checkReadRoles();
    }

    public function checkCreate(): void
    {
        $this->checkCreateRoles();
    }

    public function checkUpdate(): void
    {
        $this->checkUpdateRoles();
    }

    public function checkDelete(): void
    {
        $this->checkDeleteRoles();
    }

    public function checkList(): void
    {
        $this->checkListRoles();
    }

    public function checkClone(): void
    {
        $this->checkCloneRoles();
    }

    public function checkDownload(): void
    {
        $this->checkDownloadRoles();
    }

    public static function setRole(string $role): void
    {
        static::$readRoles = [$role];
        static::$createRoles = [$role];
        static::$updateRoles = [$role];
        static::$deleteRoles = [$role];
        static::$listRoles = [$role];
        static::$cloneRoles = [$role];
        static::$downloadRoles = [$role];
    }

    public static function setReadRole(string $role): void
    {
        static::$readRoles = [$role];
    }

    public static function resetRoles(): void
    {
        static::$readRoles = [];
        static::$createRoles = [];
        static::$updateRoles = [];
        static::$deleteRoles = [];
        static::$listRoles = [];
        static::$cloneRoles = [];
        static::$downloadRoles = [];
    }
}

class FakeListFilter
{
    public ?FilterResult $result = null;
    public array $calls = [];

    public function filter(FormInterface $form, string $entityClass): FilterResult
    {
        $this->calls[] = [$form, $entityClass];

        return $this->result ?? new FilterResult();
    }
}

class CreateFormType extends AbstractType
{
    public function getBlockPrefix(): string
    {
        return 'create';
    }
}

class UpdateFormType extends AbstractType
{
    public function getBlockPrefix(): string
    {
        return 'update';
    }
}
