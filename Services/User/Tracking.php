<?php

namespace EasyApiBundle\Services\User;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use EasyApiBundle\Entity\User\AbstractConnectionHistory;
use EasyApiBundle\Entity\User\AbstractConnectionHistory as ConnectionHistory;
use EasyApiBundle\Services\AbstractService;
use Lexik\Bundle\JWTAuthenticationBundle\Exception\JWTDecodeFailureException;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;

class Tracking extends AbstractService
{
    public const CONNECTION_HISTORY_CLASS_PARAMETER = 'easy_api.user_tracking.connection_history_class';
    public const TRACKING_ENABLE_PARAMETER = 'easy_api.user_tracking.enable';

    protected LoggerInterface $logger;
    protected ?JWTTokenManagerInterface $tokenManager;

    public function __construct(
        ContainerInterface $container,
        LoggerInterface $logger,
        ?TokenStorageInterface $tokenStorage = null,
        ?JWTTokenManagerInterface $tokenManager = null
    ) {
        parent::__construct($container, $tokenStorage);
        $this->logger = $logger;
        $this->tokenManager = $tokenManager;
    }

    /**
     * @throws \Exception
     */
    public function logConnection(UserInterface $user, Request $request, string $token, bool $isSSO = false): ?ConnectionHistory
    {
        $connectionHistoryClass = $this->getParameter(self::CONNECTION_HISTORY_CLASS_PARAMETER);

        if (null === $connectionHistoryClass) {
            throw new \Exception(self::CONNECTION_HISTORY_CLASS_PARAMETER.' must be defined to log connection');
        }

        /** @var AbstractConnectionHistory $connectionHistory */
        $connectionHistory = new $connectionHistoryClass();
        $connectionHistory->setUser($user);
        $connectionHistory->setIsSSO($isSSO);
        $connectionHistory->setIp($request->getClientIp());
        $connectionHistory->setUserAgent($request->headers->get('User-Agent'));
        $connectionHistory->setTokenValue($token);
        $connectionHistory->setLoginDate(new \DateTime());
        $connectionHistory->setLastActionDate($connectionHistory->getLoginDate());

        try {
            $this->PersistAndFlush($connectionHistory);
        } catch (UniqueConstraintViolationException|\Exception $e) {
            $this->logger->error($e->getMessage());
        }

        return $connectionHistory;
    }

    /**
     * Update date when user execute action.
     *
     * @throws \Exception
     */
    public function updateLastAction(UserInterface $user, Request $request, string $token)
    {
        $connectionHistoryClass = $this->getParameter(self::CONNECTION_HISTORY_CLASS_PARAMETER);

        if (null === $connectionHistoryClass) {
            throw new \Exception(self::CONNECTION_HISTORY_CLASS_PARAMETER.' must be defined to log connection');
        }

        $tokenId = $this->getTokenIdentifier($token);
        /** @var ConnectionHistory $connectionHistory */
        $connectionHistory = $this->getRepository($connectionHistoryClass)->findOneBy(['user' => $user->getId(), 'tokenValue' => $tokenId]);

        if (null == $connectionHistory) {
            $this->logConnection($user, $request, $tokenId);
        } else {
            $currentDate = new \DateTime();
            if ($currentDate->format('Y-m-d H:i:s') !== $connectionHistory->getLastActionDate()->format('Y-m-d H:i:s')) {
                $connectionHistory->setLastActionDate($currentDate);
                $this->persistAndFlush($connectionHistory);
            }
        }
    }

    /**
     * Take session_state if it exists, otherwise use the payload segment as identifier.
     *
     * @return mixed|string
     * @throws JWTDecodeFailureException
     */
    public function getTokenIdentifier(string $token)
    {
        if (null === $this->tokenManager) {
            throw new \LogicException('A JWT token manager is required to read the token identifier.');
        }

        $payload = $this->tokenManager->parse($token);
        if (isset($payload['session_state'])) {
            return $payload['session_state'];
        }

        $tokenParts = explode('.', $token);
        if (!isset($tokenParts[1])) {
            throw new \UnexpectedValueException('Malformed JWT token.');
        }

        return $tokenParts[1];
    }
}
