<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\DependencyInjection;

use EasyApiBundle\DependencyInjection\Configuration;
use EasyApiBundle\Tests\Fixtures\Entity\TestConnectionHistory;
use EasyApiBundle\Tests\Fixtures\Entity\TestUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

final class ConfigurationTest extends TestCase
{
    private Processor $processor;

    protected function setUp(): void
    {
        $this->processor = new Processor();
    }

    public function testDefaultsAreAppliedWhenOnlyUserClassIsProvided(): void
    {
        $config = $this->process(['user_class' => TestUser::class]);

        self::assertTrue($config['authentication']);
        self::assertSame(TestUser::class, $config['user_class']);
        self::assertSame(
            [
                'enable' => false,
                'connection_history_class' => null,
            ],
            $config['user_tracking']
        );
        self::assertSame(
            [
                'crud' => 'EasyApiBundle\\Util\\Controller\\CrudControllerTrait',
                'crud_get' => 'EasyApiBundle\\Util\\Controller\\CrudGetControllerTrait',
                'crud_list' => 'EasyApiBundle\\Util\\Controller\\CrudFilteredListControllerTrait',
                'crud_create' => 'EasyApiBundle\\Util\\Controller\\CrudCreateControllerTrait',
                'crud_update' => 'EasyApiBundle\\Util\\Controller\\CrudUpdateControllerTrait',
                'crud_delete' => 'EasyApiBundle\\Util\\Controller\\CrudDeleteControllerTrait',
                'crud_describeform' => 'EasyApiBundle\\Util\\Controller\\CrudDescribeFormControllerTrait',
            ],
            $config['traits']
        );
        self::assertTrue(trait_exists($config['traits']['crud_list']));
    }

    public function testUserClassIsRequired(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The child config "user_class" under "easy_api" must be configured.');

        $this->process([]);
    }

    public function testUserClassCannotBeEmpty(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The path "easy_api.user_class" cannot contain an empty value, but got "".');

        $this->process(['user_class' => '']);
    }

    public function testTrackingRequiresConnectionHistoryClassWhenEnabled(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('You need to specify connection_history_class.');

        $this->process([
            'user_class' => TestUser::class,
            'user_tracking' => ['enable' => true],
        ]);
    }

    public function testTrackingCanBeEnabledWithConnectionHistoryClass(): void
    {
        $config = $this->process([
            'user_class' => TestUser::class,
            'user_tracking' => [
                'enable' => true,
                'connection_history_class' => TestConnectionHistory::class,
            ],
        ]);

        self::assertSame(
            [
                'enable' => true,
                'connection_history_class' => TestConnectionHistory::class,
            ],
            $config['user_tracking']
        );
    }

    public function testAuthenticationAndTraitsCanBeCustomized(): void
    {
        $traits = [
            'crud' => 'App\\Controller\\CustomCrudTrait',
            'crud_get' => 'App\\Controller\\CustomGetTrait',
            'crud_list' => 'App\\Controller\\CustomListTrait',
            'crud_create' => 'App\\Controller\\CustomCreateTrait',
            'crud_update' => 'App\\Controller\\CustomUpdateTrait',
            'crud_delete' => 'App\\Controller\\CustomDeleteTrait',
            'crud_describeform' => 'App\\Controller\\CustomDescribeFormTrait',
        ];

        $config = $this->process([
            'authentication' => false,
            'user_class' => TestUser::class,
            'traits' => $traits,
        ]);

        self::assertFalse($config['authentication']);
        self::assertSame($traits, $config['traits']);
    }

    private function process(array $config): array
    {
        return $this->processor->processConfiguration(new Configuration(), [$config]);
    }
}
