<?php

namespace EasyApiBundle\EventListener;

use EasyApiBundle\Exception\ApiProblemException;
use EasyApiBundle\Util\ApiProblem;
use EasyApiCore\Util\ApiProblem as ApiProblemCore;
use Gedmo\Exception\UnexpectedValueException;
use Monolog\Logger;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

class ApiExceptionSubscriber implements EventSubscriberInterface
{
    protected Logger $logger;

    protected string $env;

    /**
     * ApiExceptionSubscriber constructor.
     */
    public function __construct(Logger $logger, string $env)
    {
        $this->logger = $logger;
        $this->env = $env;
    }

    /**
     * Gets the exception from event, and use an ApiProblem object to set a custom response.
     */
    public function onKernelException(ExceptionEvent $event): void
    {
        $e = $event->getThrowable();

        $apiProblem = ($e instanceof ApiProblemException) ? $e->getApiProblem() : $this->getApiProblem($e);

        $headers = $e instanceof HttpException ? $e->getHeaders() : [];
        $response = new JsonResponse($apiProblem->toArray(), $apiProblem->getStatusCode(), $headers);

        $response->headers->set('Content-Type', 'application/problem+json');
        $event->setResponse($response);
    }

    /**
     * {@inheritdoc}
     */
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onKernelException', -1]];
    }

    private function getApiProblem(\Throwable $e): ApiProblem
    {
        if ($e instanceof HttpException) {
            return new ApiProblem($e->getStatusCode(), $e->getMessage());
        } elseif ($e instanceof AuthenticationException) {
            return new ApiProblem(Response::HTTP_UNAUTHORIZED, $e->getMessage());
        } elseif ($e instanceof AccessDeniedException) {
            return new ApiProblem(Response::HTTP_FORBIDDEN, $e->getMessage());
        } elseif ($e instanceof UnexpectedValueException) {
            return new ApiProblem(Response::HTTP_BAD_REQUEST, $e->getMessage());
        }

        // Unexpected error
        $this->logger->error($e->getMessage(), $e->getTrace());

        $verbose = in_array($this->env, ['dev', 'test']);

        return new ApiProblem(
            Response::HTTP_INTERNAL_SERVER_ERROR,
            $verbose ? $e->getMessage() : ApiProblemCore::UNEXPECTED_ERROR,
            !$verbose
        );
    }
}
