<?php

namespace EasyApiBundle\Tests\Services;

use Doctrine\Bundle\DoctrineBundle\Registry;
use EasyApiBundle\Entity\User\AbstractUser;
use EasyApiBundle\Services\AbstractService;
use EasyApiBundle\Tests\Fixtures\Entity\TestUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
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
        $container = $this->createMock(ContainerInterface::class);

        self::assertSame($user, (new TestableService($container, $tokenStorage))->user());
        self::assertNull((new TestableService($container))->user());
    }

    public function testConstructorLeavesUserNullWhenTokenStorageHasNoToken(): void
    {
        $tokenStorage = $this->createMock(TokenStorageInterface::class);
        $tokenStorage->expects(self::once())->method('getToken')->willReturn(null);

        $service = new TestableService($this->createMock(ContainerInterface::class), $tokenStorage);

        self::assertNull($service->user());
    }

    public function testGetForwardsInvalidBehavior(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())
            ->method('get')
            ->with('optional_service', ContainerInterface::NULL_ON_INVALID_REFERENCE)
            ->willReturn(null);
        $service = new TestableService($container);

        self::assertNull($service->getService('optional_service', ContainerInterface::NULL_ON_INVALID_REFERENCE));
    }

    public function testContainerAccessorsAndFormCreation(): void
    {
        $serviceObject = new \stdClass();
        $registry = $this->createMock(Registry::class);
        $form = $this->createMock(FormInterface::class);
        $formFactory = $this->createMock(FormFactoryInterface::class);
        $formFactory->expects(self::once())->method('create')->with('App\Form\Type', null, ['option' => true])->willReturn($form);
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnCallback(static fn (string $id): mixed => match ($id) {
            'service' => $serviceObject,
            'doctrine' => $registry,
            'form.factory' => $formFactory,
        });
        $container->method('getParameter')->with('parameter')->willReturn('value');
        $service = new TestableService($container);

        self::assertSame($serviceObject, $service->getService('service'));
        self::assertSame($container, $service->container());
        self::assertSame($registry, $service->doctrine());
        self::assertSame('value', $service->getParameter('parameter'));
        self::assertSame($form, $service->create('App\Form\Type', null, ['option' => true]));
        self::assertArrayHasKey('form.factory', TestableService::getSubscribedServices());
        self::assertArrayHasKey('parameter_bag', TestableService::getSubscribedServices());
    }

    public function testGetDoctrineReturnsNullOnFailure(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willThrowException(new \RuntimeException('Unavailable'));

        self::assertNull((new TestableService($container))->doctrine());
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
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturnCallback(
            static fn (string $id): bool => in_array($id, ['templating', 'twig'], true)
        );
        $container->expects(self::once())->method('get')->with('templating')->willReturn($templating);
        $service = new TestableService($container);

        $response = $service->renderView('view', ['name' => 'value']);

        self::assertInstanceOf(Response::class, $response);
        self::assertSame('templating content', $response->getContent());
        self::assertSame(200, $response->getStatusCode());
    }

    public function testRenderUsesTwigAndRejectsMissingEngine(): void
    {
        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())->method('render')->with('view', [])->willReturn('twig');
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturnCallback(static fn (string $id): bool => 'twig' === $id);
        $container->method('get')->with('twig')->willReturn($twig);
        $service = new TestableService($container);
        $response = new Response('', 201);

        self::assertSame($response, $service->renderView('view', [], $response));
        self::assertSame('twig', $response->getContent());
        self::assertSame(201, $response->getStatusCode());

        $service = new TestableService($this->createMock(ContainerInterface::class));
        $this->expectException(\LogicException::class);
        $service->renderView('view');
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
        int $invalidBehavior = ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE
    ): ?object {
        return $this->get($id, $invalidBehavior);
    }

    public function container(): ContainerInterface
    {
        return $this->getContainer();
    }

    public function doctrine(): ?Registry
    {
        return $this->getDoctrine();
    }

    public function user(): ?AbstractUser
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
