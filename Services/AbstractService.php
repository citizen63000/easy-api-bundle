<?php

namespace EasyApiBundle\Services;

use Doctrine\Persistence\ManagerRegistry;
use EasyApiCore\Util\CoreUtilsTrait;
use EasyApiCore\Util\DoctrineTrait;
use EasyApiCore\Util\ParameterTrait;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ContainerInterface as DiContainerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ContainerBagInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Templating\EngineInterface;
use Symfony\Contracts\Service\Attribute\SubscribedService;
use Symfony\Contracts\Service\ServiceSubscriberInterface;
use Twig\Environment;

abstract class AbstractService implements ServiceSubscriberInterface
{
    use CoreUtilsTrait;
    use DoctrineTrait;
    use ParameterTrait;

    /**
     * @var ContainerInterface Service locator
     */
    protected ContainerInterface $container;

    protected ?UserInterface $user;

    public function __construct(ContainerInterface $container, ?TokenStorageInterface $tokenStorage = null)
    {
        $this->container = $container;
        $this->user = ($tokenStorage && $token = $tokenStorage->getToken()) ? $token->getUser() : null;
    }

    /**
     * @param $id
     * @param int $invalidBehavior
     *
     * @return object|null
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    protected function get($id, int $invalidBehavior = DiContainerInterface::EXCEPTION_ON_INVALID_REFERENCE): ?object
    {
        if (DiContainerInterface::IGNORE_ON_UNINITIALIZED_REFERENCE === $invalidBehavior) {
            throw new \LogicException('IGNORE_ON_UNINITIALIZED_REFERENCE is not supported by service locators.');
        }

        if (DiContainerInterface::EXCEPTION_ON_INVALID_REFERENCE !== $invalidBehavior && !$this->container->has($id)) {
            return null;
        }

        return $this->container->get($id);
    }

    protected function getContainer(): ContainerInterface
    {
        return $this->container;
    }

    /**
     * @return UserInterface|null
     */
    protected function getUser(): ?UserInterface
    {
        return $this->user;
    }

    /**
     * Renders a view.
     *
     * @param string $view The view name
     * @param array $parameters An array of parameters to pass to the view
     * @param Response|null $response A response instance
     *
     * @return ?Response A Response instance
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @final since version 3.4
     */
    protected function render(string $view, array $parameters = [], ?Response $response = null): ?Response
    {
        if ($this->container->has('templating')) {
            $content = $this->container->get('templating')->render($view, $parameters);
        } elseif ($this->container->has('twig')) {
            $content = $this->container->get('twig')->render($view, $parameters);
        } else {
            throw new \LogicException('You can not use the "render" method if the Templating Component or the Twig Bundle are not available. Try running "composer require symfony/twig-bundle".');
        }

        if (null === $response) {
            $response = new Response();
        }

        $response->setContent($content);

        return $response;
    }

    /**
     * Creates and returns a Form instance from the type of the form.
     * @param string $type The fully qualified class name of the form type
     * @param mixed|null $data The initial data for the form
     * @param array $options Options for the form
     * @return FormInterface
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    protected function createForm(string $type, mixed $data = null, array $options = []): FormInterface
    {
        return $this->container->get('form.factory')->create($type, $data, $options);
    }

    /**
     * @return array<string, string|SubscribedService>
     */
    public static function getSubscribedServices(): array
    {
        return [
            'serializer' => '?'.SerializerInterface::class,
            'templating' => '?'.EngineInterface::class,
            'twig' => '?'.Environment::class,
            'doctrine' => '?'.ManagerRegistry::class,
            'cache.app' => new SubscribedService(
                type: CacheItemPoolInterface::class,
                nullable: true,
                attributes: new Autowire(service: 'cache.app'),
            ),
            'form.factory' => '?'.FormFactoryInterface::class,
            'security.token_storage' => '?'.TokenStorageInterface::class,
            'security.csrf.token_manager' => '?'.CsrfTokenManagerInterface::class,
            'parameter_bag' => '?'.ContainerBagInterface::class,
        ];
    }
}
