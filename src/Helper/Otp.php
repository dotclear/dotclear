<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Helper;

use Dotclear\Helper\Html\Form\Img;
use DateTimeImmutable;
use Exception;

/**
 * @brief   One time password (otp) instance
 *
 * @author  Jean-Christian Paul Denis
 * @since   2.36
 */
abstract class Otp
{
    /**
     * Base32 dictionary.
     *
     * @var     string  BASE32_DICTIONARY
     */
    final public const BASE32_DICTIONARY = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567=';

    /**
     * Default code validity period.
     *
     * @var     int     DEFAULT_PERIOD
     */
    final public const DEFAULT_PERIOD = 30;

    /**
     * Default code length.
     *
     * @var     int     DEFAULT_DIGITS
     */
    final public const DEFAULT_DIGITS = 6;

    /**
     * Default code hmac cryptographic algorithm.
     *
     * @var     string  DEFAULT_ALGORITHM
     */
    final public const DEFAULT_ALGORITHM = 'sha1';

    /**
     * The OTP URL shema.
     *
     * @var     string  OTP_URL
     */
    final public const OTP_URL = 'otpauth://%s/%s?%s';

    /**
     * Default secret length.
     *
     * @var     int     SECRET_LENGTH
     */
    public const SECRET_LENGTH = 32;

    /**
     * Number of failed code verifications before locking verification.
     *
     * @since   2.41
     *
     * @var     int     MAX_FAILURES
     */
    public const MAX_FAILURES = 10;

    /**
     * Code verification lock duration (in seconds), after too many failures.
     *
     * @since   2.41
     *
     * @var     int     LOCK_DURATION
     */
    public const LOCK_DURATION = 900;

    /**
     * Base 32 dictionary.
     *
     * @var     array<string>
     */
    protected readonly array $base32_map ;

    /**
     * Reverse base32 dictionary.
     *
     * @var     array<int|string, int>
     */
    protected readonly array $base32_lookup;

    /**
     * The OTP type.
     */
    protected readonly string $otp_type;

    /**
     * The issuer domain.
     */
    protected string $domain = 'Undefined';

    /**
     * The user (ID).
     */
    protected string $user = '';

    /**
     * The QR code image correction level.
     */
    protected string $qrcode_correction = 'L';

    /**
     * The QR code image size (in pixels).
     */
    protected int $qrcode_size = 200;

    /**
     * The QR code image margin (in pixels).
     */
    protected int $qrcode_margin = 10;

    /**
     * The QR code image title (for HTML render).
     */
    protected string $qrcode_title = '';

    /**
     * User credential data.
     *
     * @var     array<string, mixed>
     */
    protected array $data = [];

    /**
     * The leeway.
     */
    protected int $leeway = 0;

    /**
     * Create Otp instance.
     *
     * @param   bool    $is_totp    Otp type (False for Hotp, default to Totp)
     */
    public function __construct(bool $is_totp = true)
    {
        $this->otp_type      = $is_totp ? 'totp' : 'hotp';
        $this->base32_map    = str_split(self::BASE32_DICTIONARY);
        $this->base32_lookup = array_flip($this->base32_map);
    }

    /**
     * Get Otp type.
     *
     * @return  string  totp or hotp;
     */
    public function getType(): string
    {
        return $this->otp_type;
    }

    /**
     * Set the issuer domain.
     *
     * This should be the host, but can be whatever you want.
     *
     * @param   string  $domain     The issuer domain
     *
     * @return  Otp     Self instance
     */
    public function setDomain(string $domain): self
    {
        $this->domain = $domain;

        return $this;
    }

    /**
     * Get the issuer domain.
     *
     * @return  string  The issuer domain
     */
    public function getDomain(): string
    {
        return $this->domain;
    }

    /**
     * Set the user.
     *
     * This should be the user ID
     *
     * @param   string  $user   The user
     *
     * @return  Otp     Self instance
     */
    public function setUser(string $user): self
    {
        $this->user = $user;
        $this->getCredential(); // load user credential

        return $this;
    }

    /**
     * Get the user.
     *
     * @return  string  The user
     */
    public function getUser(): string
    {
        return $this->user;
    }

    /**
     * Get current timestamp.
     *
     * @return  int     The Current timestamp
     */
    public function getTimestamp(): int
    {
        return (new DateTimeImmutable('now'))->getTimestamp();
    }

    /**
     * Set QR code correction level.
     *
     * @param   string  $correction     The QR code correction level
     *
     * @return  Otp     Self instance
     */
    public function setQrCodeCorrection(string $correction): self
    {
        $this->qrcode_correction = $correction;

        return $this;
    }

    /**
     * Set QR code size (in px).
     *
     * @param   int     $size   The QR code size
     *
     * @return  Otp     Self instance
     */
    public function setQrCodeSize(int $size): self
    {
        $this->qrcode_size = $size;

        return $this;
    }

    /**
     * Set QR code margin.
     *
     * @param   int     $margin     The QR code margin
     *
     * @return  Otp     Self instance
     */
    public function setQrCodeMargin(int $margin): self
    {
        $this->qrcode_margin = $margin;

        return $this;
    }

    /**
     * Set QR code image title (for HTML render).
     *
     * @param   string  $title  The QR code image title
     *
     * @return  Otp     Self instance
     */
    public function setQrCodeImageTitle(string $title): self
    {
        $this->qrcode_title = $title;

        return $this;
    }

    /**
     * Get QR code mime type.
     *
     * @return  string  The mime type
     */
    public function getQrCodeMimeType(): string
    {
        return 'image/png';
    }

    /**
     * Get QR code image content.
     *
     * @return  string  The QR code image content
     */
    public function getQrCodeImageData(): string
    {
        return 'data:' . $this->getQrCodeMimeType() . ';base64,' . base64_encode($this->queryQrCodeService());
    }

    /**
     * Get QR code image HTML code.
     *
     * @return  Img     The QR code image HTML Component instance
     */
    public function getQrCodeImageHtml(): Img
    {
        if (!function_exists('imagecreatetruecolor')) {
            // Assume that GD image library is not installed or enabled
            throw new Exception();
        }

        return (new Img($this->getQrCodeImageData()))->alt($this->qrcode_title ?: __('Two Factors authentication'));
    }

    /**
     * Query image generator service.
     *
     * @return  string  The image content
     */
    protected function queryQrCodeService(): string
    {
        $qrcode = (new QRCode($this->getUrl()));
        $qrcode->size($this->qrcode_size + 2 * $this->qrcode_margin);
        match ($this->qrcode_correction) {
            'L'     => $qrcode->levelLow(),
            'M'     => $qrcode->levelMid(),
            'Q'     => $qrcode->levelQrt(),
            'H'     => $qrcode->levelHigh(),
            default => $qrcode->levelAuto(),
        };

        return $qrcode->raw();
    }

    /**
     * Load credential from database.
     *
     * If theres no credential yet,
     * this MUST populate credential instance with defautl values.
     */
    abstract public function getCredential(): void;

    /**
     * Save current credential.
     */
    abstract public function setCredential(): void;

    /**
     * Delete current credential.
     */
    abstract public function delCredential(): void;

    /**
     * Fill credential from array.
     *
     * @param   array<string, mixed>    $data   The credential data
     */
    public function setData(array $data): void
    {
        $this->data = [
            'secret'    => isset($data['secret'])    && is_string($data['secret']) ? $data['secret'] : $this->createSecret(),
            'counter'   => isset($data['counter'])   && is_numeric($data['counter']) ? (int) $data['counter'] : 0, // hotp
            'period'    => isset($data['period'])    && is_numeric($data['period']) ? (int) $data['period'] : self::DEFAULT_PERIOD, // totp
            'digits'    => isset($data['digits'])    && is_numeric($data['digits']) ? (int) $data['digits'] : self::DEFAULT_DIGITS,
            'algorithm' => isset($data['algorithm']) && is_string($data['algorithm']) ? $data['algorithm'] : self::DEFAULT_ALGORITHM,
            'verified'  => isset($data['verified'])  && !empty($data['verified']),
            'timecode'  => isset($data['timecode'])  && is_numeric($data['timecode']) ? (int) $data['timecode'] : 0, // totp, last used timecode
            'failures'  => isset($data['failures'])  && is_numeric($data['failures']) ? (int) $data['failures'] : 0,
            'failed'    => isset($data['failed'])    && is_numeric($data['failed']) ? (int) $data['failed'] : 0, // last failure timestamp
        ];
    }

    /**
     * Get crendetail secret.
     *
     * @return  string  The credential secret
     */
    public function getSecret(): string
    {
        return isset($this->data['secret']) && is_string($secret = $this->data['secret']) ? $secret : $this->createSecret();
    }

    /**
     * Decode base32 encoded secret.
     *
     * @return  string  The decoded secret
     */
    public function decodeSecret(): string
    {
        return $this->base32Decode($this->getSecret());
    }

    /**
     * Create a new base32 secret.
     *
     * @return  string  The base32 encoded secret
     */
    public function createSecret(): string
    {
        return $this->base32Encode(random_bytes(abs(static::SECRET_LENGTH) ?: 16));
    }

    /**
     * Get HOTP credential counter.
     *
     * Not implemented.
     *
     * @return  int     The credential counter
     */
    public function getCounter(): int
    {
        return isset($this->data['counter']) && is_numeric($counter = $this->data['counter']) ? (int) $counter : 0;
    }

    /**
     * Get credential validity period (in seconds).
     *
     * Google Authenticator default period is 30 seconds.
     *
     * @return  int     The credential validity period
     */
    public function getPeriod(): int
    {
        return isset($this->data['period']) && is_numeric($period = $this->data['period']) ? (int) $period : self::DEFAULT_PERIOD;
    }

    /**
     * Get credential code length.
     *
     * Google Authenticator only support 6 digits.
     *
     * @return  int     The credential code length
     */
    public function getDigits(): int
    {
        return isset($this->data['digits']) && is_numeric($digits = $this->data['digits']) ? (int) $digits : self::DEFAULT_DIGITS;
    }

    /**
     * Get hmac encryption algorithm.
     *
     * Google Authenticator only support sha1 encryption.
     *
     * @return  string  The hmac encryption algorithm
     */
    public function getAlgorithm(): string
    {
        return isset($this->data['algorithm']) && is_string($algorithm = $this->data['algorithm']) ? $algorithm : self::DEFAULT_ALGORITHM;
    }

    /**
     * Check if a credential was verified.
     *
     * @return  bool    True if it was verified
     */
    public function isVerified(): bool
    {
        return (bool) ($this->data['verified'] ?? false);
    }

    /**
     * Set a credential as verified.
     */
    public function setAsVerified(): void
    {
        $this->data['verified'] = true;
    }

    /**
     * Set a leeway (in seconds) for code time.
     *
     * Leeway must be lower than credentail period.
     *
     * @param   int     $seconds    The leeway
     *
     * @return  Otp     Self instance
     */
    public function setLeeway(int $seconds): self
    {
        if ($seconds >= 0) {
            $this->leeway = $seconds;
        }

        return $this;
    }

    /**
     * Get leeway (in seconds).
     *
     * @return  int     The leeway
     */
    public function getLeeway(): int
    {
        return $this->leeway;
    }

    /**
     * Get a code.
     *
     * @param   int     $input  The timestamp (topt) or counter (hotp)
     *
     * @return  string  The code
     */
    public function getCode(int $input): string
    {
        $timecode = $this->getType() === 'hotp' ? $input : (int) floor($input / $this->getPeriod());

        return $this->generateCode($timecode);
    }

    /**
     * Check if code verification is locked after too many failures.
     *
     * @since   2.41
     *
     * @phpstan-impure
     */
    public function isLocked(): bool
    {
        $failures = isset($this->data['failures']) && is_numeric($failures = $this->data['failures']) ? (int) $failures : 0;
        $failed   = isset($this->data['failed'])   && is_numeric($failed = $this->data['failed']) ? (int) $failed : 0;

        return $failures >= static::MAX_FAILURES && $failed + static::LOCK_DURATION > time();
    }

    /**
     * Verify a code.
     *
     * A code can be used only once, and verification is locked
     * for a while after too many failures (see isLocked()).
     *
     * @param   string  $code   The code to verify
     *
     * @return  bool    True if code is valid
     */
    public function verifyCode(#[\SensitiveParameter] string $code): bool
    {
        $verified = false;

        if (!$this->isLocked()) {
            if ($this->getType() === 'hotp') {
                $counter = $this->getCounter();
                if (hash_equals($this->getCode($counter), $code)) {
                    // A code can be used only once
                    $this->data['counter'] = $counter + 1;
                    $verified              = true;
                }
            } else {
                $verified = $this->compareTimeCodes($code);
            }
        }

        if ($verified) {
            // if verification succeeded, set credential as verified
            $this->setAsVerified();
            $this->data['failures'] = 0;
            $this->data['failed']   = 0;
        } else {
            // Count failures, even when locked, to keep lock while someone is trying
            $failures               = isset($this->data['failures']) && is_numeric($failures = $this->data['failures']) ? (int) $failures : 0;
            $this->data['failures'] = $failures + 1;
            $this->data['failed']   = time();
        }

        // then store update credential values
        $this->setCredential();

        if (!$verified) {
            // Avoid time attacks by measuring server response time during user existence check
            sleep(random_int(2, 5));
        }

        return $verified;
    }

    /**
     * Compare given Totp code with instance Totp codes, in leeway.
     *
     * A code that has already been used (or an older one) is refused.
     *
     * @param   string  $code       The code to compare
     *
     * @return  bool    True if codes match
     */
    protected function compareTimeCodes(#[\SensitiveParameter] string $code): bool
    {
        $ts = $this->getTimestamp();

        if ($this->getLeeway() === 0) {
            $timestamps = [$ts];
        } else {
            if ($this->getLeeway() >= $this->getPeriod() || $ts - $this->getLeeway() < 0) {
                throw new Exception('Invalid time leeway');
            }

            $timestamps = [$ts - $this->getLeeway(), $ts, $ts + $this->getLeeway()];
        }

        $last = isset($this->data['timecode']) && is_numeric($last = $this->data['timecode']) ? (int) $last : 0;
        foreach ($timestamps as $timestamp) {
            $timecode = (int) floor($timestamp / $this->getPeriod());
            if ($timecode > $last && hash_equals($this->getCode($timestamp), $code)) {
                // Keep used timecode, a code can be used only once
                $this->data['timecode'] = $timecode;

                return true;
            }
        }

        return false;
    }

    /**
     * Compare given Totp code with instance Totp code.
     *
     * @deprecated  since 2.41, use verifyCode() instead
     *
     * @param   int     $timestamp  The time to verifiy code
     * @param   string  $code       The code to compare
     *
     * @return  bool    True if codes match
     */
    protected function compareTimeCode(int $timestamp, #[\SensitiveParameter] string $code): bool
    {
        if (hash_equals($this->getCode($timestamp), $code)) {
            // if verification succeeded, set credential as verified
            $this->setAsVerified();
            // then store update credential values
            $this->setCredential();

            return true;
        }

        return false;
    }

    /**
     * Get otpauth URL.
     *
     * @see https://github.com/google/google-authenticator/wiki/Key-Uri-Format
     *
     * @return  string  The otpauth URL
     */
    public function getUrl(): string
    {
        $params = [
            'secret' => $this->getSecret(),
            'issuer' => $this->getDomain(),
        ];

        // optionnal parameters
        if ($this->getDigits() !== self::DEFAULT_DIGITS) {
            $params['digits'] = $this->getDigits();
        }

        if ($this->getPeriod() !== self::DEFAULT_PERIOD) {
            $params['period'] = $this->getPeriod();
        }

        if ($this->getAlgorithm() !== self::DEFAULT_ALGORITHM) {
            $params['algorithm'] = strtoupper($this->getAlgorithm());
        }

        // hotp parameter
        if ($this->getType() === 'hotp') {
            $params['counter'] = (string) $this->getCounter();
        }

        return sprintf(
            self::OTP_URL,
            $this->getType(),
            rawurlencode($this->getDomain() . ':' . $this->getUser()),
            http_build_query($params, '', '&')
        );
    }

    /**
     * Generate code.
     *
     * Input could be a timecode for Totp or counter for Hotp.
     *
     * @param   int     $input  The timecode or counter
     *
     * @return  string  The code
     */
    protected function generateCode(int $input): string
    {
        $hash = hash_hmac($this->getAlgorithm(), $this->intToByteString($input), $this->decodeSecret(), true);
        if (($unpacked = unpack('C*', $hash)) === false) {
            throw new Exception('Invalid cryptographic data.');
        }

        $hmac = array_values($unpacked);
        if ($hmac === []) {
            throw new Exception('Invalid cryptographic data.');
        }

        // @phpstan-ignore binaryOp.invalid
        $offset = ($hmac[count($hmac) - 1] & 0xF);

        // @phpstan-ignore binaryOp.invalid,binaryOp.invalid,binaryOp.invalid,binaryOp.invalid
        $code = ($hmac[$offset] & 0x7F) << 24 | ($hmac[$offset + 1] & 0xFF) << 16 | ($hmac[$offset + 2] & 0xFF) << 8 | ($hmac[$offset + 3] & 0xFF);

        $otp = $code % (10 ** $this->getDigits());

        return str_pad((string) $otp, $this->getDigits(), '0', STR_PAD_LEFT);
    }

    /**
     * Convert integer to bytes string.
     *
     * @param   int     $int    The integer to convert
     *
     * @return  string  The converted string
     */
    protected function intToByteString(int $int): string
    {
        $result = [];
        while ($int !== 0) {
            $result[] = chr($int & 0xFF);
            $int >>= 8;
        }

        return str_pad(implode('', array_reverse($result)), 8, "\000", STR_PAD_LEFT);
    }

    /**
     * Encode string to base32.
     *
     * @param   string  $input      The string to encode
     * @param   bool    $padding    Remove padding
     *
     * @return  string  The base32 encoded string
     */
    public function base32Encode(string $input, bool $padding = true): string
    {
        if ($input === '') {
            return '';
        }

        $input        = str_split($input);
        $binaryString = '';
        $counter      = count($input);
        for ($i = 0; $i < $counter; $i++) {
            $binaryString .= str_pad(base_convert((string) ord($input[$i]), 10, 2), 8, '0', STR_PAD_LEFT);
        }

        $fiveBitBinaryArray = str_split($binaryString, 5);
        $base32             = '';
        $i                  = 0;
        while ($i < count($fiveBitBinaryArray)) {
            $base32 .= $this->base32_map[(int) base_convert(str_pad($fiveBitBinaryArray[$i], 5, '0'), 2, 10)];
            $i++;
        }

        if ($padding && ($x = strlen($binaryString) % 40) !== 0) {
            if ($x === 8) {
                $base32 .= str_repeat($this->base32_map[32], 6);
            } elseif ($x === 16) {
                $base32 .= str_repeat($this->base32_map[32], 4);
            } elseif ($x === 24) {
                $base32 .= str_repeat($this->base32_map[32], 3);
            } elseif ($x === 32) {
                $base32 .= $this->base32_map[32];
            }
        }

        return $base32;
    }

    /**
     * Decode base32 to string.
     *
     * @param   string  $input      The base32 string to decode
     *
     * @return  string  The decoded string
     */
    public function base32Decode(string $input): string
    {
        if ($input === '') {
            return '';
        }

        $paddingCharCount = substr_count($input, $this->base32_map[32]);
        $allowedValues    = [6,4,3,1,0];
        if (!in_array($paddingCharCount, $allowedValues, true)) {
            return '';
        }

        for ($i = 0; $i < 4; $i++) {
            if ($paddingCharCount === $allowedValues[$i] && substr($input, -($allowedValues[$i])) !== str_repeat($this->base32_map[32], $allowedValues[$i])) {
                return '';
            }
        }

        $input = str_replace('=', '', $input);
        $input = str_split($input);
        foreach ($input as $char) {
            if (!array_key_exists($char, $this->base32_lookup)) {
                return '';
            }
        }

        $binary  = '';
        $counter = count($input);
        for ($i = 0; $i < $counter; $i += 8) {
            $x = '';
            if (!in_array($input[$i], $this->base32_map, true)) {
                return '';
            }

            for ($j = 0; $j < 8; $j++) {
                $x .= str_pad(base_convert((string) @$this->base32_lookup[@$input[$i + $j]], 10, 2), 5, '0', STR_PAD_LEFT);
            }

            $eightbits = str_split($x, 8);
            for ($z = 0; $z < count($eightbits); $z++) {
                $codepoint = (int) base_convert($eightbits[$z], 2, 10);
                $codepoint = max(0, min(255, $codepoint));
                $binary .= ((bool) ($y = chr($codepoint)) || ord($y) === 48) ? $y : '';
            }
        }

        return $binary;
    }
}
