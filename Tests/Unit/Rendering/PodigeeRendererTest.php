<?php

declare(strict_types=1);

namespace Ayacoo\Podigee\Tests\Unit\Rendering;

use Ayacoo\Podigee\Event\ModifyPodigeeOutputEvent;
use Ayacoo\Podigee\Helper\PodigeeHelper;
use Ayacoo\Podigee\Rendering\PodigeeRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Rendering\FileRendererInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManager;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PodigeeRendererTest extends UnitTestCase
{
    private PodigeeRenderer $subject;

    protected bool $resetSingletonInstances = true;

    protected function setUp(): void
    {
        parent::setUp();

        $eventDispatcherMock = $this->getMockBuilder(EventDispatcherInterface::class)->getMock();

        $configurationManagerMock = $this->getMockBuilder(ConfigurationManager::class)
            ->onlyMethods(['getConfiguration'])
            ->disableOriginalConstructor()
            ->getMock();

        $this->subject = new PodigeeRenderer($eventDispatcherMock, $configurationManagerMock);
    }

    #[Test]
    public function hasFileRendererInterface(): void
    {
        self::assertInstanceOf(FileRendererInterface::class, $this->subject);
    }

    #[Test]
    public function canRenderWithMatchingMimeTypeReturnsTrue(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['fal']['onlineMediaHelpers']['podigee'] = PodigeeHelper::class;

        $fileResourceMock = $this->createMock(File::class);
        $fileResourceMock->expects(self::any())->method('getMimeType')->willReturn('audio/podigee');
        $fileResourceMock->expects(self::any())->method('getExtension')->willReturn('podigee');

        $result = $this->subject->canRender($fileResourceMock);
        self::assertTrue($result);
    }

    #[Test]
    public function canRenderWithMatchingMimeTypeReturnsFalse(): void
    {
        $fileResourceMock = $this->createMock(File::class);
        $fileResourceMock->expects(self::any())->method('getMimeType')->willReturn('audio/podigee');
        $fileResourceMock->expects(self::any())->method('getExtension')->willReturn('podigee');

        $result = $this->subject->canRender($fileResourceMock);
        self::assertFalse($result);
    }

    #[Test]
    #[DataProvider('getPrivacySettingWithExistingConfigReturnsBooleanDataProvider')]
    public function getPrivacySettingWithExistingConfigReturnsBoolean(array $pluginConfig, bool $expected)
    {
        $eventDispatcherMock = $this->getMockBuilder(EventDispatcherInterface::class)->getMock();

        $configurationManagerMock = $this->getMockBuilder(ConfigurationManager::class)
            ->onlyMethods(['getConfiguration'])
            ->disableOriginalConstructor()
            ->getMock();

        $configurationManagerMock
            ->expects(self::atLeastOnce())
            ->method('getConfiguration')
            ->with(ConfigurationManagerInterface::CONFIGURATION_TYPE_FULL_TYPOSCRIPT)
            ->willReturn($pluginConfig);

        $subject = new PodigeeRenderer($eventDispatcherMock, $configurationManagerMock);

        $params = [];
        $methodName = 'getPrivacySetting';
        $result = $this->buildReflectionForProtectedFunction($methodName, $params, $subject);

        self::assertEquals($expected, $result);
    }

    public static function getPrivacySettingWithExistingConfigReturnsBooleanDataProvider(): array
    {
        return [
            'Privacy setting true' => [
                [
                    'plugin.' => [
                        'tx_podigee.' => [
                            'settings.' => [
                                'privacy' => true,
                            ],
                        ],
                    ],
                ],
                true,
            ],
            'Privacy setting false' => [
                [
                    'plugin.' => [
                        'tx_podigee.' => [
                            'settings.' => [
                                'privacy' => false,
                            ],
                        ],
                    ],
                ],
                false,
            ],
            'Privacy setting non-existing' => [
                [],
                false,
            ],
        ];
    }

    #[Test]
    public function renderWihtIframeAndWithoutPrivacyReturnsPodigeeHtml(): void
    {
        $videoId = 'https://subdomain.podigee.io/podcast-title';
        $iframe = '<iframe src="' . $videoId . '/embed?context=website" style="border: 0" border="0" height="100" ';
        $iframe .= 'width="100%"></iframe>';
        $expected = $iframe;

        $fileResourceMock = $this->createMock(File::class);
        $fileResourceMock->expects(self::any())->method('getMimeType')->willReturn('audio/podigee');
        $fileResourceMock->expects(self::any())->method('getExtension')->willReturn('podigee');

        $extensionConfigurationMock = $this->createMock(ExtensionConfiguration::class);
        GeneralUtility::addInstance(ExtensionConfiguration::class, $extensionConfigurationMock);
        $expectedConfiguration = ['display' => 'iframe'];
        $extensionConfigurationMock->method('get')->with('podigee')->willReturn($expectedConfiguration);

        $event = new ModifyPodigeeOutputEvent($expected);
        $eventDispatcherMock = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcherMock->expects(self::once())->method('dispatch')->with($event)->willReturn($event);

        $configurationManagerMock = $this->getMockBuilder(ConfigurationManager::class)
            ->onlyMethods(['getConfiguration'])
            ->disableOriginalConstructor()
            ->getMock();

        $podigeeHelperMock = $this->getMockBuilder(PodigeeRenderer::class)
            ->setConstructorArgs([$eventDispatcherMock, $configurationManagerMock])
            ->onlyMethods(['getVideoIdFromFile'])
            ->getMock();
        $podigeeHelperMock->method('getVideoIdFromFile')->with($fileResourceMock)->willReturn($videoId);

        $result = $podigeeHelperMock->render($fileResourceMock, 100, 100);
        self::assertSame($expected, $result);
    }

    #[Test]
    public function renderWithIframeAndPrivacyReturnsPodigeeHtml(): void
    {
        $videoId = 'https://subdomain.podigee.io/podcast-title';
        $expected = '<iframe data-name="script-podigee" data-src="' . $videoId . '/embed?context=website" ';
        $expected .= 'style="border: 0" border="0" height="100" width="100%"></iframe>';

        $fileResourceMock = $this->createMock(File::class);
        $fileResourceMock->expects(self::any())->method('getMimeType')->willReturn('audio/podigee');
        $fileResourceMock->expects(self::any())->method('getExtension')->willReturn('podigee');

        $event = new ModifyPodigeeOutputEvent($expected);
        $eventDispatcherMock = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcherMock->expects(self::once())->method('dispatch')->with($event)->willReturn($event);

        $configurationManagerMock = $this->getMockBuilder(ConfigurationManager::class)
            ->onlyMethods(['getConfiguration'])
            ->disableOriginalConstructor()
            ->getMock();

        $pluginConfig = [
            'plugin.' => [
                'tx_podigee.' => [
                    'settings.' => [
                        'privacy' => true,
                    ],
                ],
            ],
        ];

        $configurationManagerMock
            ->expects(self::atLeastOnce())
            ->method('getConfiguration')
            ->with(ConfigurationManagerInterface::CONFIGURATION_TYPE_FULL_TYPOSCRIPT)
            ->willReturn($pluginConfig);

        $videoId = 'https://subdomain.podigee.io/podcast-title';

        $extensionConfigurationMock = $this->createMock(ExtensionConfiguration::class);
        GeneralUtility::addInstance(ExtensionConfiguration::class, $extensionConfigurationMock);
        $expectedConfiguration = ['display' => 'iframe'];
        $extensionConfigurationMock->method('get')->with('podigee')->willReturn($expectedConfiguration);

        $podigeeHelperMock = $this->getMockBuilder(PodigeeRenderer::class)
            ->setConstructorArgs([$eventDispatcherMock, $configurationManagerMock])
            ->onlyMethods(['getVideoIdFromFile'])
            ->getMock();
        $podigeeHelperMock->method('getVideoIdFromFile')->with($fileResourceMock)->willReturn($videoId);

        $result = $podigeeHelperMock->render($fileResourceMock, 100, 100);
        self::assertSame($expected, $result);
    }

    #[Test]
    public function renderWithJavaScriptAndPrivacyReturnsPodigeeHtml(): void
    {
        $videoId = 'https://subdomain.podigee.io/podcast-title';
        $expected = '<script class="podigee-podcast-player" nonce="" ';
        $expected .= 'src="https://player.podigee-cdn.net/podcast-player/javascripts/';
        $expected .= 'podigee-podcast-player.js" data-configuration="' . $videoId;
        $expected .= '/embed?context=external"></script>';

        $fileResourceMock = $this->createMock(File::class);
        $fileResourceMock->expects(self::any())->method('getMimeType')->willReturn('audio/podigee');
        $fileResourceMock->expects(self::any())->method('getExtension')->willReturn('podigee');

        $event = new ModifyPodigeeOutputEvent($expected);
        $eventDispatcherMock = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcherMock->expects(self::once())->method('dispatch')->with($event)->willReturn($event);

        $configurationManagerMock = $this->getMockBuilder(ConfigurationManager::class)
            ->onlyMethods(['getConfiguration'])
            ->disableOriginalConstructor()
            ->getMock();

        $pluginConfig = [
            'plugin.' => [
                'tx_podigee.' => [
                    'settings.' => [
                        'privacy' => true,
                    ],
                ],
            ],
        ];

        $configurationManagerMock
            ->expects(self::atLeastOnce())
            ->method('getConfiguration')
            ->with(ConfigurationManagerInterface::CONFIGURATION_TYPE_FULL_TYPOSCRIPT)
            ->willReturn($pluginConfig);

        $videoId = 'https://subdomain.podigee.io/podcast-title';

        $extensionConfigurationMock = $this->createMock(ExtensionConfiguration::class);
        GeneralUtility::addInstance(ExtensionConfiguration::class, $extensionConfigurationMock);
        $expectedConfiguration = ['display' => 'javascript'];
        $extensionConfigurationMock->method('get')->with('podigee')->willReturn($expectedConfiguration);

        $podigeeHelperMock = $this->getMockBuilder(PodigeeRenderer::class)
            ->setConstructorArgs([$eventDispatcherMock, $configurationManagerMock])
            ->onlyMethods(['getVideoIdFromFile'])
            ->getMock();
        $podigeeHelperMock->method('getVideoIdFromFile')->with($fileResourceMock)->willReturn($videoId);

        $result = $podigeeHelperMock->render($fileResourceMock, 100, 100);
        self::assertSame($expected, $result);
    }

    #[Test]
    public function renderJavaScriptGeneratesExpectedPodigeeEmbedCode(): void
    {
        $videoId = 'https://subdomain.podigee.io/podcast-title';

        $params = [$videoId];
        $methodName = 'renderJavaScript';
        $result = $this->buildReflectionForProtectedFunction($methodName, $params, $this->subject);

        self::assertStringContainsString('podigee-podcast-player', $result);
        self::assertStringContainsString('nonce', $result);
        self::assertStringContainsString('data-configuration', $result);
        self::assertStringContainsString('embed?context=external', $result);
        self::assertStringContainsString('https://player.podigee-cdn.net/podcast-player/', $result);
    }

    /**
     * The media id is read from the file content, so the output has to be safe for any value
     */
    #[Test]
    #[DataProvider('renderDoesNotAllowMarkupInjectionDataProvider')]
    public function renderDoesNotAllowMarkupInjection(string $display, bool $privacy, string $videoId): void
    {
        $result = $this->renderWithVideoId($display, $privacy, $videoId);

        $document = new \DOMDocument();
        $document->loadHTML('<body>' . $result . '</body>', LIBXML_NOERROR);
        $elements = $document->getElementsByTagName('body')->item(0)?->getElementsByTagName('*');

        self::assertNotNull($elements);
        self::assertCount(1, $elements);
        $element = $elements->item(0);
        self::assertInstanceOf(\DOMElement::class, $element);

        if ($display === 'iframe') {
            $expectedAttributes = $privacy
                ? ['data-name', 'data-src', 'style', 'border', 'height', 'width']
                : ['src', 'style', 'border', 'height', 'width'];
            $urlAttribute = $privacy ? 'data-src' : 'src';
            $suffix = '/embed?context=website';
        } else {
            $expectedAttributes = ['class', 'nonce', 'src', 'data-configuration'];
            $urlAttribute = 'data-configuration';
            $suffix = '/embed?context=external';
        }
        self::assertSame($expectedAttributes, array_keys(iterator_to_array($element->attributes)));
        self::assertSame($videoId . $suffix, $element->getAttribute($urlAttribute));
    }

    public static function renderDoesNotAllowMarkupInjectionDataProvider(): \Generator
    {
        $videoIds = [
            'closing script' => 'https://evil.podigee.io/c"></script><svg/onload=alert(1)>',
            'closing iframe' => 'https://evil.podigee.io/c"></iframe><svg/onload=alert(1)>',
            'additional attribute' => 'https://evil.podigee.io/c" onload="alert(1)',
            // Valid url without any special characters, see replacement of "src" in privacy mode
            'src in url' => 'https://evil.podigee.io/src/onload=alert(1)/',
        ];
        foreach (['iframe', 'javascript'] as $display) {
            foreach ([false, true] as $privacy) {
                foreach ($videoIds as $name => $videoId) {
                    yield $display . ($privacy ? ' with privacy: ' : ': ') . $name => [$display, $privacy, $videoId];
                }
            }
        }
    }

    #[Test]
    #[DataProvider('replaceIframeSourceDataProvider')]
    public function replaceIframeSourceOnlyReplacesAttribute(string $html, string $expected): void
    {
        $result = $this->buildReflectionForProtectedFunction('replaceIframeSource', [$html], $this->subject);

        self::assertSame($expected, $result);
    }

    public static function replaceIframeSourceDataProvider(): array
    {
        return [
            'first attribute' => [
                '<iframe src="https://a.podigee.io/src"></iframe>',
                '<iframe data-name="script-podigee" data-src="https://a.podigee.io/src"></iframe>',
            ],
            'other attributes first' => [
                '<iframe title=\'a>b src="c"\' src="https://a.podigee.io/1"></iframe>',
                '<iframe title=\'a>b src="c"\' data-name="script-podigee" data-src="https://a.podigee.io/1"></iframe>',
            ],
            'line breaks and upper case' => [
                "<IFRAME\n  loading=lazy\n  SRC = 'https://a.podigee.io/1'></IFRAME>",
                "<IFRAME\n  loading=lazy\n  data-name=\"script-podigee\" data-src = 'https://a.podigee.io/1'></IFRAME>",
            ],
            'already replaced' => [
                '<iframe data-src="https://a.podigee.io/1"></iframe>',
                '<iframe data-src="https://a.podigee.io/1"></iframe>',
            ],
        ];
    }

    #[Test]
    #[DataProvider('displayDataProvider')]
    public function renderWithoutValidMediaIdReturnsEmptyString(string $display): void
    {
        self::assertSame('', $this->renderWithVideoId($display, false, ''));
    }

    public static function displayDataProvider(): array
    {
        return [
            'iframe' => ['iframe'],
            'javascript' => ['javascript'],
        ];
    }

    private function renderWithVideoId(string $display, bool $privacy, string $videoId): string
    {
        $extensionConfigurationMock = $this->createMock(ExtensionConfiguration::class);
        $extensionConfigurationMock->method('get')->with('podigee')->willReturn(['display' => $display]);
        GeneralUtility::addInstance(ExtensionConfiguration::class, $extensionConfigurationMock);

        $eventDispatcherMock = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcherMock->method('dispatch')->willReturnArgument(0);

        $configurationManagerMock = $this->createMock(ConfigurationManager::class);
        $configurationManagerMock->method('getConfiguration')->willReturn(
            ['plugin.' => ['tx_podigee.' => ['settings.' => ['privacy' => $privacy]]]]
        );

        $subject = $this->getMockBuilder(PodigeeRenderer::class)
            ->setConstructorArgs([$eventDispatcherMock, $configurationManagerMock])
            ->onlyMethods(['getVideoIdFromFile'])
            ->getMock();
        $subject->method('getVideoIdFromFile')->willReturn($videoId);

        $result = $subject->render($this->createMock(File::class), 100, 100);
        // The configuration instance is not consumed if there is nothing to render
        GeneralUtility::purgeInstances();

        return $result;
    }

    protected function buildReflectionForProtectedFunction(
        string $methodName,
        array $params,
        PodigeeRenderer $subject
    ): mixed {
        $reflectionCalendar = new \ReflectionClass($subject);
        $method = $reflectionCalendar->getMethod($methodName);
        return $method->invokeArgs($subject, $params);
    }
}
