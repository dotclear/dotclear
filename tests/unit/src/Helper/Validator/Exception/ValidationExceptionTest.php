<?php

declare(strict_types=1);

namespace Dotclear\Helper\Validator\Exception;

use Exception;
use PHPUnit\Framework\TestCase;

/**
 * @covers ValidationException
 */
final class ValidationExceptionTest extends TestCase
{
    public function testConstructor(): void
    {
        $errors    = ['field1' => 'Error 1', 'field2' => 'Error 2'];
        $exception = new ValidationException($errors);

        $this->assertSame($errors, $exception->getErrors());
    }

    public function testConstructorWithCode(): void
    {
        $errors    = ['error' => 'test'];
        $exception = new ValidationException($errors, 123);

        $this->assertSame(123, $exception->getCode());
    }

    public function testConstructorWithPreviousException(): void
    {
        $previous  = new Exception('Previous');
        $errors    = ['error' => 'test'];
        $exception = new ValidationException($errors, 0, $previous);

        $this->assertSame($previous, $exception->getPrevious());
    }

    public function testGetErrors(): void
    {
        $errors    = ['name' => 'Required', 'email' => 'Invalid'];
        $exception = new ValidationException($errors);

        $this->assertSame($errors, $exception->getErrors());
    }

    public function testGetFirstError(): void
    {
        $errors    = ['field1' => 'Error 1', 'field2' => 'Error 2'];
        $exception = new ValidationException($errors);

        $this->assertSame('Error 1', $exception->getFirstError());
    }

    public function testGetFirstErrorWithEmptyErrors(): void
    {
        $exception = new ValidationException([]);

        $this->assertSame('', $exception->getFirstError());
    }

    public function testGetError(): void
    {
        $errors    = ['field1' => 'Error 1', 'field2' => 'Error 2'];
        $exception = new ValidationException($errors);

        $this->assertSame('Error 1', $exception->getError('field1'));
        $this->assertSame('Error 2', $exception->getError('field2'));
    }

    public function testGetErrorNonExistent(): void
    {
        $errors    = ['field1' => 'Error 1'];
        $exception = new ValidationException($errors);

        $this->assertSame('', $exception->getError('nonexistent'));
    }

    public function testHasError(): void
    {
        $errors    = ['field1' => 'Error 1', 'field2' => 'Error 2'];
        $exception = new ValidationException($errors);

        $this->assertTrue($exception->hasError('field1'));
        $this->assertTrue($exception->hasError('field2'));
        $this->assertFalse($exception->hasError('nonexistent'));
    }

    public function testMessage(): void
    {
        $errors    = ['field1' => 'Error 1', 'field2' => 'Error 2'];
        $exception = new ValidationException($errors);

        $this->assertStringContainsString('Error 1', $exception->getMessage());
        $this->assertStringContainsString('Error 2', $exception->getMessage());
    }

    public function testEmptyErrors(): void
    {
        $exception = new ValidationException([]);

        $this->assertSame([], $exception->getErrors());
        $this->assertSame('', $exception->getFirstError());
        $this->assertFalse($exception->hasError('any'));
    }
}
