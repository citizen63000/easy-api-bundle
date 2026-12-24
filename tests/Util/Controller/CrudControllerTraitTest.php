<?php

namespace EasyApiBundle\Tests\Util\Controller;

use EasyApiBundle\Util\Controller\CrudCloneControllerTrait;
use EasyApiBundle\Util\Controller\CrudControllerTrait;
use EasyApiBundle\Util\Controller\CrudDownloadControllerTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class CrudControllerTraitTest extends TestCase
{
    private CrudControllerHost $controller;
    private Request $request;
    private object $entity;
    private Response $response;

    protected function setUp(): void
    {
        $this->controller = new CrudControllerHost();
        $this->request = new Request();
        $this->entity = new \stdClass();
        $this->response = new Response('result');
        $this->controller->entity = $this->entity;
        $this->controller->response = $this->response;
    }

    public function testCreateChecksRolesBeforeCreating(): void
    {
        self::assertSame($this->response, $this->controller->create($this->request));
        self::assertSame(['checkCreateRoles', 'doCreateEntity'], $this->controller->calls);
    }

    public function testReadChecksRolesBeforeLoadingEntity(): void
    {
        self::assertSame($this->response, $this->controller->read($this->request));
        self::assertSame(['checkReadRoles', 'getEntityOfRequest', 'doGetEntity'], $this->controller->calls);
    }

    public function testUpdateChecksRolesBeforeLoadingAndUpdatingEntity(): void
    {
        self::assertSame($this->response, $this->controller->update($this->request));
        self::assertSame(['checkUpdateRoles', 'getEntityOfRequest', 'doUpdateEntity'], $this->controller->calls);
        self::assertSame($this->entity, $this->controller->receivedEntity);
    }

    public function testUpdateStopsWhenRoleCheckFails(): void
    {
        $controller = new class extends CrudControllerHost {
            protected function checkUpdateRoles(): void
            {
                $this->calls[] = __FUNCTION__;

                throw new AccessDeniedException();
            }
        };

        try {
            $controller->update($this->request);
            self::fail('An AccessDeniedException was expected.');
        } catch (AccessDeniedException $exception) {
            self::assertSame(['checkUpdateRoles'], $controller->calls);
        }
    }

    public function testDeleteChecksRolesBeforeDeleting(): void
    {
        self::assertSame($this->response, $this->controller->delete($this->request));
        self::assertSame(['checkDeleteRoles', 'getEntityOfRequest', 'doDeleteEntity'], $this->controller->calls);
    }

    public function testCloneChecksRolesBeforeCloning(): void
    {
        self::assertSame($this->response, $this->controller->clone($this->request));
        self::assertSame(['checkCloneRoles', 'getEntityOfRequest', 'doCloneEntity'], $this->controller->calls);
    }

    public function testDownloadChecksRolesBeforeDownloading(): void
    {
        self::assertSame($this->response, $this->controller->download($this->request));
        self::assertSame(['checkDownloadRoles', 'getEntityOfRequest', 'doDownloadMedia'], $this->controller->calls);
    }

    public function testListChecksRolesBeforeFiltering(): void
    {
        self::assertSame($this->response, $this->controller->list($this->request));
        self::assertSame(['checkListRoles', 'doGetEntityFilteredList'], $this->controller->calls);
    }

    public function testDescribeFormDelegatesToController(): void
    {
        self::assertSame($this->response, $this->controller->describeForm($this->request));
        self::assertSame(['doGetDescribeForm'], $this->controller->calls);
    }

    public function testCrudAttributesCanBeInstantiated(): void
    {
        foreach (['create', 'read', 'update', 'delete', 'clone', 'download', 'list', 'describeForm'] as $methodName) {
            $method = new \ReflectionMethod($this->controller, $methodName);
            $instances = array_map(
                static fn (\ReflectionAttribute $attribute): object => $attribute->newInstance(),
                $method->getAttributes()
            );

            self::assertNotEmpty($instances, $methodName);
        }
    }
}

class CrudControllerHost
{
    use CrudControllerTrait;
    use CrudCloneControllerTrait;
    use CrudDownloadControllerTrait;

    public const ?string entityClass = \stdClass::class;
    public const ?string entityCreateTypeClass = \stdClass::class;
    public const ?string entityUpdateTypeClass = \stdClass::class;
    public const ?array serializationGroups = ['public'];
    public const ?array listSerializationGroups = ['public'];
    public const string entityFilterTypeClass = \stdClass::class;
    public const array filterFields = [];
    public const array filterSortFields = [];

    public array $calls = [];
    public object $entity;
    public Response $response;
    public object $receivedEntity;

    protected function checkCreateRoles(): void { $this->calls[] = __FUNCTION__; }
    protected function checkReadRoles(): void { $this->calls[] = __FUNCTION__; }
    protected function checkUpdateRoles(): void { $this->calls[] = __FUNCTION__; }
    protected function checkDeleteRoles(): void { $this->calls[] = __FUNCTION__; }
    protected function checkCloneRoles(): void { $this->calls[] = __FUNCTION__; }
    protected function checkDownloadRoles(): void { $this->calls[] = __FUNCTION__; }
    protected function checkListRoles(): void { $this->calls[] = __FUNCTION__; }

    protected function getEntityOfRequest(Request $request): object
    {
        $this->calls[] = __FUNCTION__;

        return $this->entity;
    }

    protected function doCreateEntity(Request $request): Response
    {
        $this->calls[] = __FUNCTION__;

        return $this->response;
    }

    protected function doGetEntity(Request $request, object $entity): Response
    {
        $this->calls[] = __FUNCTION__;
        $this->receivedEntity = $entity;

        return $this->response;
    }

    protected function doUpdateEntity(Request $request, object $entity): Response
    {
        $this->calls[] = __FUNCTION__;
        $this->receivedEntity = $entity;

        return $this->response;
    }

    protected function doDeleteEntity(object $entity): Response
    {
        $this->calls[] = __FUNCTION__;

        return $this->response;
    }

    protected function doCloneEntity(object $entity): Response
    {
        $this->calls[] = __FUNCTION__;

        return $this->response;
    }

    protected function doDownloadMedia(object $entity): Response
    {
        $this->calls[] = __FUNCTION__;

        return $this->response;
    }

    protected function doGetEntityFilteredList(Request $request): Response
    {
        $this->calls[] = __FUNCTION__;

        return $this->response;
    }

    protected function doGetDescribeForm(Request $request): Response
    {
        $this->calls[] = __FUNCTION__;

        return $this->response;
    }
}
