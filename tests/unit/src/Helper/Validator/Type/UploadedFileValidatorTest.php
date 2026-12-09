<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Type;

use ArrayObject;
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

    /**
     * Successful file validation requires a genuine HTTP-uploaded temporary file.
     *
     * @param array{name: string, type: string, tmp_name: string, error: int, size: int, full_path?: string} $upload
     */
    private function skipUnlessUploadedFile(array $upload): void
    {
        if (!is_uploaded_file($upload['tmp_name'])) {
            $this->markTestSkipped('A genuine HTTP-uploaded file is required');
        }
    }

    protected function setUp(): void
    {
        $this->validator = new UploadedFileValidator();
    }

    public function testValidatesSingleFileEntry(): void
    {
        $upload = $this->upload();
        $this->skipUnlessUploadedFile($upload);

        $this->assertSame($upload, $this->validator->validate($upload));
    }

    public function testValidatesOptionalFullPath(): void
    {
        $upload = [...$this->upload(), 'full_path' => 'photos/photo.jpg'];
        $this->skipUnlessUploadedFile($upload);

        $this->assertSame($upload, $this->validator->validate($upload));
    }

    public function testAcceptsArrayObject(): void
    {
        $upload = $this->upload();
        $this->skipUnlessUploadedFile($upload);

        $this->assertSame($upload, $this->validator->validate(new ArrayObject($upload)));
    }

    public function testAppliesMaximumSizeRule(): void
    {
        $upload = $this->upload();
        $this->skipUnlessUploadedFile($upload);

        $this->assertSame($upload, $this->validator->validate($upload, null, ['max_size' => 1024]));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Uploaded file exceeds maximum size');
        $this->validator->validate($upload, null, ['max_size' => 1000]);
    }

    public function testRejectsNoFileUploadStatus(): void
    {
        $upload = [...$this->upload(), 'error' => UPLOAD_ERR_NO_FILE, 'tmp_name' => '', 'size' => 0];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid uploaded file');
        $this->validator->validate($upload);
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

    public function testRejectsUnsupportedRules(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid uploaded file');
        $this->validator->validate($this->upload(), null, ['mime' => ['image/jpeg']]);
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
        $this->skipUnlessUploadedFile($upload);
        $validator = Validator::create(
            ['avatar' => ['type' => 'uploadedFile']],
            ['avatar' => $upload]
        );

        $this->assertSame($upload, $validator->get('avatar'));
    }
}
