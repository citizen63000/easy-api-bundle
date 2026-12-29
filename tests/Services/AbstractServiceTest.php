<?php

namespace EasyApiBundle\Tests\Services;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectManager;
use Doctrine\Persistence\ObjectRepository;
use EasyApiBundle\Services\AbstractService;
use EasyApiBundle\Tests\Fixtures\Entity\TestUser;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface as DiContainerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBagInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;
use Twig\Environment;

class AbstractServiceTest extends TestCase
{
    public function testConstructorTracksUserWhenTokenIsAvailable(): void
    {
        $user = new TestUser();
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $tokenStorage = $this->createMock(TokenStorageInterface::class);
        $tokenStorage->method('getToken')->willReturn($token);
        $container = $this->createLocator([]);

        self::assertSame($user, (new TestableService($container, $tokenStorage))->user());
        self::assertNull((new TestableService($container))->user());
    }

    public function testConstructorTracksAnyUserInterface(): void
    {
        $user = new InMemoryUser('user', 'password');
        $token = $this->createMock(TokenInterface::class);
        $token->method('getUser')->willReturn($user);
        $tokenStorage = $this->createMock(TokenStorageInterface::class);
        $tokenStorage->method('getToken')->willReturn($token);

        $service = new TestableService($this->createLocator([]), $tokenStorage);

        self::assertSame($user, $service->user());
    }

    public function testConstructorLeavesUserNullWhenTokenStorageHasNoToken(): void
    {
        $tokenStorage = $this->createMock(TokenStorageInterface::class);
        $tokenStorage->expects(self::once())->method('getToken')->willReturn(null);

        $service = new TestableService($this->createLocator([]), $tokenStorage);

        self::assertNull($service->user());
    }

    /**
     * @dataProvider nullInvalidBehaviorProvider
     */
    public function testGetReturnsNullForMissingServiceWithNonThrowingInvalidBehavior(int $invalidBehavior): void
    {
        $service = new TestableService($this->createLocator([]));

        self::assertNull($service->getService('optional_service', $invalidBehavior));
    }

    public static function nullInvalidBehaviorProvider(): array
    {
        return [
            'null on invalid reference' => [DiContainerInterface::NULL_ON_INVALID_REFERENCE],
            'runtime exception on invalid reference' => [DiContainerInterface::RUNTIME_EXCEPTION_ON_INVALID_REFERENCE],
            'ignore on invalid reference' => [DiContainerInterface::IGNORE_ON_INVALID_REFERENCE],
        ];
    }

    public function testGetRejectsIgnoreOnUninitializedReference(): void
    {
        $service = new TestableService($this->createLocator([]));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('IGNORE_ON_UNINITIALIZED_REFERENCE is not supported by service locators.');
        $service->getService('optional_service', DiContainerInterface::IGNORE_ON_UNINITIALIZED_REFERENCE);
    }

    public function testGetThrowsForMissingServiceByDefault(): void
    {
        $service = new TestableService($this->createLocator([]));

        $this->expectException(NotFoundExceptionInterface::class);
        $service->getService('missing_service');
    }

    public function testLocatorAccessorsParameterBagAndFormCreation(): void
    {
        $serviceObject = new \stdClass();
        $registry = $this->createMock(Registry::class);
        $form = $this->createMock(FormInterface::class);
        $formFactory = $this->createMock(FormFactoryInterface::class);
        $formFactory->expects(self::once())->method('create')->with('App\Form\Type', null, ['option' => true])->willReturn($form);
        $parameterBag = $this->createMock(ContainerBagInterface::class);
        $parameterBag->expects(self::once())->method('get')->with('parameter')->willReturn('value');
        $container = $this->createLocator([
            'service' => $serviceObject,
            'doctrine' => $registry,
            'form.factory' => $formFactory,
            'parameter_bag' => $parameterBag,
        ]);
        $service = new TestableService($container);

        self::assertSame($serviceObject, $service->getService('service'));
        self::assertSame($container, $service->container());
        self::assertSame($registry, $service->doctrine());
        self::assertSame('value', $service->getParameter('parameter'));
        self::assertSame($form, $service->create('App\Form\Type', null, ['option' => true]));
        self::assertArrayHasKey('form.factory', TestableService::getSubscribedServices());
        self::assertArrayHasKey('parameter_bag', TestableService::getSubscribedServices());
    }

    public function testGetParameterRejectsMissingParameterBag(): void
    {
        $service = new TestableService($this->createLocator([]));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('A Symfony container or a PSR-11 locator providing the "parameter_bag" service is required to retrieve parameters.');
        $service->getParameter('parameter');
    }

    public function testGetParameterRejectsInvalidParameterBag(): void
    {
        $service = new TestableService($this->createLocator(['parameter_bag' => new \stdClass()]));

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage(\sprintf('The "parameter_bag" service must implement "%s".', ContainerBagInterface::class));
        $service->getParameter('parameter');
    }

    public function testGetDoctrineRejectsMissingDoctrineBundle(): void
    {
        $service = new TestableService($this->createLocator([]));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The DoctrineBundle is not registered in your application. Try running "composer require symfony/orm-pack".');
        $service->doctrine();
    }

    public function testGetDoctrineRejectsInvalidService(): void
    {
        $service = new TestableService($this->createLocator(['doctrine' => new \stdClass()]));

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage(\sprintf('The "doctrine" service must implement "%s".', ManagerRegistry::class));
        $service->doctrine();
    }

    public function testDoctrinePersistenceAndUserClassUtilities(): void
    {
        $entity = new \stdClass();
        $repository = $this->createMock(ObjectRepository::class);
        $entityManager = $this->createMock(ObjectManager::class);
        $entityManager->expects(self::once())->method('persist')->with($entity);
        $entityManager->expects(self::exactly(2))->method('flush');
        $entityManager->expects(self::once())->method('remove')->with($entity);
        $registry = $this->createMock(Registry::class);
        $registry->method('getManager')->willReturn($entityManager);
        $registry->expects(self::once())->method('getRepository')->with('App\Entity\Article')->willReturn($repository);
        $parameterBag = $this->createMock(ContainerBagInterface::class);
        $parameterBag->expects(self::once())->method('get')->with('easy_api.user_class')->willReturn(TestUser::class);
        $service = new TestableService($this->createLocator([
            'doctrine' => $registry,
            'parameter_bag' => $parameterBag,
        ]));

        self::assertSame($entityManager, $service->entityManager());
        self::assertSame($repository, $service->repository('App\Entity\Article'));
        self::assertSame($entity, $service->persist($entity));
        $service->remove($entity);
        self::assertSame(TestUser::class, $service->userClassname());
    }

    public function testCacheIsResolvedFromLocator(): void
    {
        $cache = $this->createMock(CacheItemPoolInterface::class);
        $service = new TestableService($this->createLocator(['cache.app' => $cache]));

        self::assertSame($cache, $service->cache());
        self::assertArrayHasKey('cache.app', TestableService::getSubscribedServices());
    }

    public function testRenderPrefersTemplatingAndCreatesANewResponse(): void
    {
        $templating = $this->createMock(TemplatingEngine::class);
        $templating->expects(self::once())
            ->method('render')
            ->with('view', ['name' => 'value'])
            ->willReturn('templating content');
        $twig = $this->createMock(Environment::class);
        $twig->expects(self::never())->method('render');
        $service = new TestableService($this->createLocator([
            'templating' => $templating,
            'twig' => $twig,
        ]));

        $response = $service->renderView('view', ['name' => 'value']);

        self::assertInstanceOf(Response::class, $response);
        self::assertSame('templating content', $response->getContent());
        self::assertSame(200, $response->getStatusCode());
    }

    public function testRenderUsesTwigAndRejectsMissingEngine(): void
    {
        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())->method('render')->with('view', [])->willReturn('twig');
        $service = new TestableService($this->createLocator(['twig' => $twig]));
        $response = new Response('', 201);

        self::assertSame($response, $service->renderView('view', [], $response));
        self::assertSame('twig', $response->getContent());
        self::assertSame(201, $response->getStatusCode());

        $service = new TestableService($this->createLocator([]));
        $this->expectException(\LogicException::class);
        $service->renderView('view');
    }

    private function createLocator(array $services): ServiceLocator
    {
        $factories = [];
        foreach ($services as $id => $service) {
            $factories[$id] = static fn (): mixed => $service;
        }

        return new ServiceLocator($factories);
    }
}

interface TemplatingEngine
{
    public function render(string $view, array $parameters = []): string;
}

class TestableService extends AbstractService
{
    public function getService(
        string $id,
        int $invalidBehavior = DiContainerInterface::EXCEPTION_ON_INVALID_REFERENCE
    ): ?object {
        return $this->get($id, $invalidBehavior);
    }

    public function container(): ContainerInterface
    {
        return $this->getContainer();
    }

    public function doctrine(): ?ManagerRegistry
    {
        return $this->getDoctrine();
    }

    public function entityManager(): ?ObjectManager
    {
        return $this->getEntityManager();
    }

    public function repository(string $repository): ObjectRepository
    {
        return $this->getRepository($repository);
    }

    public function persist(mixed $entity): mixed
    {
        return $this->persistAndFlush($entity);
    }

    public function remove(mixed $entity): void
    {
        $this->removeAndFlush($entity);
    }

    public function userClassname(): string
    {
        return $this->getUserClassname();
    }

    public function cache(): CacheItemPoolInterface
    {
        return $this->getCache();
    }

    public function user(): ?UserInterface
    {
        return $this->getUser();
    }

    public function renderView(string $view, array $parameters = [], ?Response $response = null): ?Response
    {
        return $this->render($view, $parameters, $response);
    }

    public function create(string $type, mixed $data = null, array $options = []): FormInterface
    {
        return $this->createForm($type, $data, $options);
    }
}
