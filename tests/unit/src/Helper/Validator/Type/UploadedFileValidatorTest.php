<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use ArrayObject;
use Dotclear\Helper\Validator\Exception\SchemaException;
use Dotclear\Helper\Validator\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @covers UploadedFileValidator
 */
final class UploadedFileValidatorTest extends TestCase
{
    private UploadedFileValidator $validator;

    /**
     * @return array{name: string, type: string, tmp_name: string, error: int, size: int}
     */
    private function upload(): array
    {
        return [
            'name'     => 'photo.jpg',
            'type'     => 'image/jpeg',
            'tmp_name' => '/tmp/php-upload',
            'error'    => UPLOAD_ERR_OK,
            'size'     => 1024,
        ];
    }

    protected function setUp(): void
    {
        $this->validator = new UploadedFileValidator(static fn (string $path): bool => true);
    }

    public function testValidatesSingleFileEntry(): void
    {
        $upload = $this->upload();

        $this->assertSame($upload, $this->validator->validate($upload));
    }

    public function testValidatesOptionalFullPath(): void
    {
        $upload = [...$this->upload(), 'full_path' => 'photos/photo.jpg'];

        $this->assertSame($upload, $this->validator->validate($upload));
    }

    public function testAcceptsArrayObject(): void
    {
        $upload = $this->upload();

        $this->assertSame($upload, $this->validator->validate(new ArrayObject($upload)));
    }

    public function testAppliesMaximumSizeRule(): void
    {
        $upload = $this->upload();

        $this->assertSame($upload, $this->validator->validate($upload, null, ['max_size' => 1024]));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Uploaded file exceeds maximum size');
        $this->validator->validate($upload, null, ['max_size' => 1000]);
    }

    public function testRejectsPathThatIsNotAnUploadedFile(): void
    {
        $validator = new UploadedFileValidator();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid uploaded file');
        $validator->validate($this->upload());
    }

    public function testRejectsMissingRequiredEntry(): void
    {
        $upload = $this->upload();
        unset($upload['tmp_name']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing uploaded file field "tmp_name"');
        $this->validator->validate($upload);
    }

    public function testRejectsInvalidEntryTypes(): void
    {
        $upload = [...$this->upload(), 'size' => '1024'];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid uploaded file field types');
        $this->validator->validate($upload);
    }

    public function testRejectsInvalidErrorCode(): void
    {
        $upload = [...$this->upload(), 'error' => 99];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid uploaded file error code');
        $this->validator->validate($upload);
    }

    public function testRejectsNegativeSize(): void
    {
        $upload = [...$this->upload(), 'size' => -1];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Uploaded file size cannot be negative');
        $this->validator->validate($upload);
    }

    public function testRejectsFilters(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Filters cannot be applied to an uploaded file');
        $this->validator->validate($this->upload(), null, [], ['trim']);
    }

    public function testNoErrorOnlyRejectsUploadWithError(): void
    {
        $upload = [...$this->upload(), 'error' => UPLOAD_ERR_PARTIAL];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('File uploaded with error');
        $this->validator->validate($upload, null, ['no_error_only' => true]);
    }

    public function testNoErrorOnlyAllowsSuccessfulUpload(): void
    {
        $upload = $this->upload();

        $this->assertSame(
            $upload,
            $this->validator->validate($upload, null, ['no_error_only' => true])
        );
    }

    public function testMaximumSizeRuleRejectsInvalidLimits(): void
    {
        foreach (['1024', -1] as $limit) {
            try {
                $this->validator->validate($this->upload(), null, ['max_size' => $limit]);
                $this->fail('Expected invalid max_size rule to be rejected');
            } catch (SchemaException $exception) {
                $this->assertStringContainsString('"max_size"', $exception->getMessage());
            }
        }
    }

    public function testUnknownRuleIsRejected(): void
    {
        $this->expectException(SchemaException::class);
        $this->expectExceptionMessage('Unknown rule "max_szie"');
        $this->validator->validate($this->upload(), null, ['max_szie' => 1024]);
    }

    public function testNoErrorOnlyDisabledAllowsUploadWithError(): void
    {
        $upload = [...$this->upload(), 'error' => UPLOAD_ERR_PARTIAL];

        $this->assertSame(
            $upload,
            $this->validator->validate($upload, null, ['no_error_only' => false])
        );
    }

    public function testMaximumSizeRuleAcceptsExactLimit(): void
    {
        $upload = $this->upload();

        $this->assertSame(
            $upload,
            $this->validator->validate($upload, null, ['max_size' => 1024])
        );
    }

    public function testEmptyAndNullValuesUseDefault(): void
    {
        $this->assertSame('fallback', $this->validator->validate(null, 'fallback'));
        $this->assertSame('fallback', $this->validator->validate('', 'fallback'));
    }

    public function testRejectsNonArrayValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected uploaded file data');
        $this->validator->validate('not a file');
    }

    public function testRejectsInvalidFullPathType(): void
    {
        $upload = [...$this->upload(), 'full_path' => null];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid uploaded file full_path');
        $this->validator->validate($upload);
    }

    public function testAllowsEachPhpUploadErrorCodeInStructure(): void
    {
        foreach ([
            UPLOAD_ERR_INI_SIZE,
            UPLOAD_ERR_FORM_SIZE,
            UPLOAD_ERR_PARTIAL,
            UPLOAD_ERR_NO_FILE,
            UPLOAD_ERR_NO_TMP_DIR,
            UPLOAD_ERR_CANT_WRITE,
            UPLOAD_ERR_EXTENSION,
        ] as $error) {
            $upload = [...$this->upload(), 'error' => $error];
            $this->assertSame($upload, $this->validator->validate($upload));
        }
    }

    public function testRejectsTransposedMultipleUploadStructure(): void
    {
        $upload = [
            'name'     => ['photo.jpg'],
            'type'     => ['image/jpeg'],
            'tmp_name' => ['/tmp/php-upload'],
            'error'    => [UPLOAD_ERR_OK],
            'size'     => [1024],
        ];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid uploaded file field types');
        $this->validator->validate($upload);
    }

    public function testCanBeUsedAsRegisteredType(): void
    {
        $upload    = $this->upload();
        Validator::addTypeValidator('uploadedFileTest', $this->validator);

        try {
            $validator = Validator::create(
                ['avatar' => ['type' => 'uploadedFileTest']],
                ['avatar' => $upload]
            );

            $this->assertSame($upload, $validator->get('avatar'));
        } finally {
            Validator::removeTypeValidator('uploadedFileTest');
        }
    }
}
