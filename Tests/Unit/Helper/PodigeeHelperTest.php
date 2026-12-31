<?php

declare(strict_types=1);

namespace Ayacoo\Podigee\Tests\Unit\Helper;

use Ayacoo\Podigee\Helper\PodigeeHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\AbstractOEmbedHelper;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PodigeeHelperTest extends UnitTestCase
{
    private PodigeeHelper $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subject = new PodigeeHelper('podigee');
    }

    #[Test]
    public function isAbstractOEmbedHelper(): void
    {
        self::assertInstanceOf(AbstractOEmbedHelper::class, $this->subject);
    }

    #[Test]
    public function getMetaDataWithOEmbedData()
    {
        $fileMock = $this->getMockBuilder(File::class)
            ->disableOriginalConstructor()
            ->getMock();

        $extensionConfigurationMock = $this->createMock(ExtensionConfiguration::class);
        GeneralUtility::addInstance(ExtensionConfiguration::class, $extensionConfigurationMock);
        $expectedConfiguration = ['width' => 150, 'height' => 150];
        $extensionConfigurationMock->method('get')->with('podigee')->willReturn($expectedConfiguration);

        $expectedMetaData = [
            'width' => 150,
            'height' => 150,
            'title' => 'Sample Title',
            'podigee_thumbnail' => 'https://podigee.com/thumbnail.jpg',
        ];

        // Mocking the getOnlineMediaId() and getOEmbedData() methods
        $podigeeHelper = $this->getMockBuilder(PodigeeHelper::class)
            ->onlyMethods(['getOnlineMediaId', 'getOEmbedData'])
            ->disableOriginalConstructor()
            ->getMock();

        $podigeeHelper->method('getOnlineMediaId')->willReturn('123456');
        $podigeeHelper->method('getOEmbedData')
            ->with('123456')
            ->willReturn([
                'title' => 'Sample Title',
                'thumbnail_url' => 'https://podigee.com/thumbnail.jpg',
            ]);

        $metaData = $podigeeHelper->getMetaData($fileMock);

        self::assertEquals($expectedMetaData, $metaData);
    }

    #[Test]
    public function getMetaDataWithoutOEmbedData()
    {
        $fileMock = $this->getMockBuilder(File::class)
            ->disableOriginalConstructor()
            ->getMock();

        $extensionConfigurationMock = $this->createMock(ExtensionConfiguration::class);
        GeneralUtility::addInstance(ExtensionConfiguration::class, $extensionConfigurationMock);
        $expectedConfiguration = ['width' => 150, 'height' => 150];
        $extensionConfigurationMock->method('get')->with('podigee')->willReturn($expectedConfiguration);

        // Mocking the getOnlineMediaId() and getOEmbedData() methods
        $podigeeHelper = $this->getMockBuilder(PodigeeHelper::class)
            ->onlyMethods(['getOnlineMediaId', 'getOEmbedData'])
            ->disableOriginalConstructor()
            ->getMock();

        $podigeeHelper->method('getOnlineMediaId')->willReturn('123456');
        $podigeeHelper->method('getOEmbedData')
            ->with('123456')
            ->willReturn([]);

        $metaData = $podigeeHelper->getMetaData($fileMock);

        self::assertEmpty($metaData);
    }

    #[Test]
    public function getPublicUrlReturnsPublicUrl()
    {
        $videoId = 'https://subdomain.podigee.io/podcast-title';

        $fileMock = $this->getMockBuilder(File::class)
            ->disableOriginalConstructor()
            ->getMock();

        $podigeeHelperMock = $this->getMockBuilder(PodigeeHelper::class)
            ->onlyMethods(['getOnlineMediaId'])
            ->disableOriginalConstructor()
            ->getMock();
        $podigeeHelperMock->method('getOnlineMediaId')->with($fileMock)->willReturn($videoId);

        $result = $podigeeHelperMock->getPublicUrl($fileMock);
        $expectedUrl = 'https://subdomain.podigee.io/podcast-title';
        self::assertEquals($expectedUrl, $result);
    }

    #[Test]
    #[DataProvider('getVideoIdDataProvider')]
    public function getVideoIdWithValidUrlReturnsAudioIdOrNull(string $url, mixed $expectedVideoId)
    {
        $params = [$url];
        $methodName = 'getVideoId';
        $actualAudioId = $this->buildReflectionForProtectedFunction($methodName, $params);

        self::assertSame($expectedVideoId, $actualAudioId);
    }

    public static function getVideoIdDataProvider(): array
    {
        return [
            ['https://subdomain.podigee.io/podcast-title', 'https://subdomain.podigee.io/podcast-title'],
            ['https://podigee.io/', null],
            ['https://www.podigee.io/', null],
            ['https://google.com', null],
            [
                'https://subdomain.podigee.io/12-podcast-title?a=1&b=2#t=10',
                'https://subdomain.podigee.io/12-podcast-title?a=1&b=2#t=10',
            ],
            'markup in path' => ['https://evil.podigee.io/c"></script><svg/onload=alert(document.domain)>', null],
            'markup in query' => ['https://evil.podigee.io/c?"></script><svg onload=alert(1)>', null],
            'markup in fragment' => ['https://evil.podigee.io/c#"></iframe><svg onload=alert(1)>', null],
            'quote in path' => ['https://evil.podigee.io/c"onload="alert(1)', null],
            'javascript scheme' => ['javascript:alert(1)//.podigee.io/c', null],
        ];
    }

    #[Test]
    #[DataProvider('getOnlineMediaIdDataProvider')]
    public function getOnlineMediaIdOnlyReturnsValidPodigeeUrls(string $fileContent, string $expected): void
    {
        $fileMock = $this->createMock(File::class);
        $fileMock->method('getUid')->willReturn(1);
        $fileMock->method('getSize')->willReturn(strlen($fileContent));
        $fileMock->method('getContents')->willReturn($fileContent);

        self::assertSame($expected, $this->subject->getOnlineMediaId($fileMock));
        self::assertSame($expected, $this->subject->getPublicUrl($fileMock));
    }

    public static function getOnlineMediaIdDataProvider(): array
    {
        return [
            'valid url' => [
                "https://subdomain.podigee.io/podcast-title\n",
                'https://subdomain.podigee.io/podcast-title',
            ],
            'markup' => ['https://evil.podigee.io/c"></script><svg/onload=alert(1)>', ''],
            'javascript scheme' => ['javascript:alert(1)//', ''],
            'foreign host' => ['https://example.com/podcast-title', ''],
            'empty file' => ['', ''],
        ];
    }

    #[Test]
    #[DataProvider('getPreviewImageIgnoresForeignUrlsDataProvider')]
    public function getPreviewImageIgnoresForeignUrls(string $thumbnailUrl): void
    {
        $requestFactoryMock = $this->createMock(RequestFactory::class);
        $requestFactoryMock->expects(self::never())->method('request');
        GeneralUtility::addInstance(RequestFactory::class, $requestFactoryMock);

        $result = $this->getPreviewImageForThumbnail($thumbnailUrl);
        // The request factory must not be consumed
        GeneralUtility::purgeInstances();

        self::assertSame(['', null], $result);
    }

    public static function getPreviewImageIgnoresForeignUrlsDataProvider(): array
    {
        return [
            'local path' => [__FILE__],
            'file scheme' => ['file://' . __FILE__],
            'php filter' => ['php://filter/resource=' . __FILE__],
            'internal url' => ['http://127.0.0.1/image.jpg'],
            'foreign host' => ['https://example.com/image.jpg'],
            'similar host' => ['https://evil-podigee-cdn.net/image.jpg'],
            'host as subdomain' => ['https://images.podigee-cdn.net.example.com/image.jpg'],
            'host as user' => ['https://images.podigee-cdn.net@example.com/image.jpg'],
        ];
    }

    #[Test]
    public function getPreviewImageStoresImage(): void
    {
        $image = (string)base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', true);
        $this->addRequestFactoryWithResponse($image);

        [$fileName, $content] = $this->getPreviewImageForThumbnail('https://images.podigee-cdn.net/0x,s1/image.jpg');

        self::assertStringEndsWith('/podigee_' . md5('https://subdomain.podigee.io/podcast-title') . '.jpg', $fileName);
        self::assertSame($image, $content);
    }

    #[Test]
    public function getPreviewImageDoesNotStoreOtherContent(): void
    {
        $this->addRequestFactoryWithResponse('<script>alert(1)</script>');

        $result = $this->getPreviewImageForThumbnail('https://images.podigee-cdn.net/0x,s1/image.jpg');

        self::assertSame(['', null], $result);
    }

    private function addRequestFactoryWithResponse(string $content): void
    {
        $stream = (new StreamFactory())->createStream($content);
        $stream->rewind();
        $response = new Response($stream);
        $requestFactoryMock = $this->createMock(RequestFactory::class);
        $requestFactoryMock->expects(self::once())->method('request')->willReturn($response);
        GeneralUtility::addInstance(RequestFactory::class, $requestFactoryMock);
    }

    /**
     * @return array{0: string, 1: string|null} returned file name and content of the stored file
     */
    private function getPreviewImageForThumbnail(string $thumbnailUrl): array
    {
        $videoId = 'https://subdomain.podigee.io/podcast-title';
        $folder = sys_get_temp_dir() . '/' . uniqid('podigee', true) . '/';
        mkdir($folder);

        $fileMock = $this->createMock(File::class);
        $fileMock->method('getProperties')->willReturn(['podigee_thumbnail' => $thumbnailUrl]);
        $fileMock->method('getExtension')->willReturn('podigee');

        $podigeeHelper = $this->getMockBuilder(PodigeeHelper::class)
            ->onlyMethods(['getOnlineMediaId', 'getTempFolderPath'])
            ->disableOriginalConstructor()
            ->getMock();
        $podigeeHelper->method('getOnlineMediaId')->willReturn($videoId);
        $podigeeHelper->method('getTempFolderPath')->willReturn($folder);

        $fileName = $podigeeHelper->getPreviewImage($fileMock);

        $storedFile = $folder . 'podigee_' . md5($videoId) . '.jpg';
        $content = null;
        if (file_exists($storedFile)) {
            $content = (string)file_get_contents($storedFile);
            unlink($storedFile);
        }
        rmdir($folder);

        return [$fileName, $content];
    }

    private function buildReflectionForProtectedFunction(string $methodName, array $params)
    {
        $reflectionCalendar = new \ReflectionClass($this->subject);
        $method = $reflectionCalendar->getMethod($methodName);
        return $method->invokeArgs($this->subject, $params);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        // Clean up the GeneralUtility instance pool to remove the mock
        GeneralUtility::purgeInstances();
    }
}
