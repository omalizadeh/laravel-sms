<?php

namespace Omalizadeh\SMS\Drivers\FarazSMS;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Omalizadeh\SMS\Drivers\Contracts\BulkSMSSender;
use Omalizadeh\SMS\Drivers\Contracts\Driver;
use Omalizadeh\SMS\Drivers\Contracts\TemplateSMSSender;
use Omalizadeh\SMS\Exceptions\InvalidSMSConfigurationException;
use Omalizadeh\SMS\Exceptions\InvalidSMSParameterException;
use Omalizadeh\SMS\Exceptions\SendingSMSFailedException;
use Omalizadeh\SMS\Requests\SendBulkSMSRequest;
use Omalizadeh\SMS\Requests\SendSMSRequest;
use Omalizadeh\SMS\Requests\SendTemplateSMSRequest;
use Omalizadeh\SMS\Responses\SendBulkSMSResponse;
use Omalizadeh\SMS\Responses\SendSMSResponse;

class FarazSMS extends Driver implements BulkSMSSender, TemplateSMSSender
{
    private const BASE_URL = 'https://api.iranpayamak.com';

    /**
     * @throws InvalidSMSConfigurationException
     * @throws InvalidSMSParameterException
     * @throws SendingSMSFailedException
     * @throws ConnectionException
     */
    public function send(SendSMSRequest $request): SendSMSResponse
    {
        $responseJson = $this->callApi($this->getSMSSendingURL(), $this->simplePayload(
            $request->getMessage(),
            [$this->normalizeRecipient($request->getPhoneNumber())],
            $request->getSender(),
        ));

        return new SendSMSResponse($this->extractMessageId($responseJson));
    }

    /**
     * FarazSMS accepts the whole recipient list as one send request.
     *
     * @throws InvalidSMSConfigurationException
     * @throws InvalidSMSParameterException
     * @throws SendingSMSFailedException
     * @throws ConnectionException
     */
    public function sendBulk(SendBulkSMSRequest $request): SendBulkSMSResponse
    {
        $phoneNumbers = $request->getPhoneNumbers();

        if ($phoneNumbers === []) {
            throw new InvalidSMSParameterException('FarazSMS bulk sms phone numbers can not be empty.');
        }

        $recipients = array_map(
            fn(mixed $phoneNumber): string => $this->normalizeRecipient((string) $phoneNumber),
            $phoneNumbers,
        );

        $responseJson = $this->callApi($this->getBulkSMSSendingURL(), $this->simplePayload(
            $request->getMessage(),
            $recipients,
            $request->getSender(),
        ));
        $messageId = $this->extractMessageId($responseJson);

        return new SendBulkSMSResponse(
            records: array_map(
                fn(): SendSMSResponse => new SendSMSResponse($messageId),
                $recipients,
            ),
            bulkId: (string) $messageId,
        );
    }

    /**
     * @throws InvalidSMSConfigurationException
     * @throws InvalidSMSParameterException
     * @throws SendingSMSFailedException
     * @throws ConnectionException
     */
    public function sendTemplate(SendTemplateSMSRequest $request): SendSMSResponse
    {
        $template = $request->getTemplate();
        $data = [
            'code' => is_string($template) ? $template : (string) $template,
            'recipient' => $this->normalizeRecipient($request->getPhoneNumber()),
            'line_number' => $this->resolveLineNumber($request->getSender()),
            'number_format' => $this->getNumberFormat(),
        ];
        $attributes = $this->formatAttributes($request->getParameters());

        if ($attributes !== []) {
            $data['attributes'] = $attributes;
        }

        $responseJson = $this->callApi($this->getTemplateSMSSendingURL(), $data);

        return new SendSMSResponse($this->extractMessageId($responseJson));
    }

    public function getSMSSendingURL(): string
    {
        return self::BASE_URL . '/ws/v1/sms/simple';
    }

    public function getBulkSMSSendingURL(): string
    {
        return $this->getSMSSendingURL();
    }

    public function getTemplateSMSSendingURL(): string
    {
        return self::BASE_URL . '/ws/v1/sms/pattern';
    }

    /**
     * @param array<int, string> $recipients
     * @return array<string, mixed>
     * @throws InvalidSMSConfigurationException
     * @throws InvalidSMSParameterException
     */
    protected function simplePayload(string $text, array $recipients, ?string $sender): array
    {
        return [
            'text' => $text,
            'recipients' => $recipients,
            'line_number' => $this->resolveLineNumber($sender),
            'number_format' => $this->getNumberFormat(),
        ];
    }

    /**
     * @throws InvalidSMSConfigurationException
     * @throws SendingSMSFailedException
     * @throws ConnectionException
     */
    protected function callApi(string $url, array $data): array
    {
        $apiKey = $this->getConfig('api_key');

        if (!is_string($apiKey) || trim($apiKey) === '') {
            throw new InvalidSMSConfigurationException('Invalid faraz_sms api_key.');
        }

        $response = Http::asJson()
            ->acceptJson()
            ->withHeaders([
                'Api-Key' => $apiKey,
            ])
            ->post($url, $data);

        $responseJson = $response->json();

        if (!is_array($responseJson) || !isset($responseJson['status']) || !is_string($responseJson['status'])) {
            throw new SendingSMSFailedException(
                'Invalid response from FarazSMS: ' . $response->body(),
                $response->status(),
            );
        }

        if ($responseJson['status'] !== 'success') {
            throw new SendingSMSFailedException(
                $this->extractErrorMessage($responseJson),
                $response->status(),
            );
        }

        return $responseJson;
    }

    /**
     * @throws InvalidSMSConfigurationException
     * @throws InvalidSMSParameterException
     */
    protected function resolveLineNumber(?string $sender): string
    {
        if (is_string($sender) && $sender !== '') {
            if (preg_match('/^[0-9]+$/', $sender) !== 1) {
                throw new InvalidSMSParameterException('FarazSMS line number must contain digits only.');
            }

            return $sender;
        }

        $lineNumber = $this->getConfig('default_from_number');

        if (!is_string($lineNumber) || preg_match('/^[0-9]+$/', $lineNumber) !== 1) {
            throw new InvalidSMSConfigurationException('Invalid faraz_sms line number.');
        }

        return $lineNumber;
    }

    /**
     * @throws InvalidSMSParameterException
     */
    protected function normalizeRecipient(string $phoneNumber): string
    {
        $digits = preg_replace('/\D+/', '', $phoneNumber);

        if (!is_string($digits)) {
            $digits = '';
        }

        if (str_starts_with($digits, '0098') && strlen($digits) === 14) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '98') && strlen($digits) === 12) {
            $digits = '0' . substr($digits, 2);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '9')) {
            $digits = '0' . $digits;
        }

        if (preg_match('/^09\d{9}$/', $digits) !== 1) {
            throw new InvalidSMSParameterException(
                'FarazSMS recipient must be an Iranian mobile number in 09xxxxxxxxx format.',
            );
        }

        return $digits;
    }

    /**
     * @throws InvalidSMSConfigurationException
     */
    protected function getNumberFormat(): string
    {
        $numberFormat = $this->getConfig('number_format');

        if ($numberFormat === null || $numberFormat === '') {
            return 'english';
        }

        if (!is_string($numberFormat) || !in_array($numberFormat, ['english', 'persian'], true)) {
            throw new InvalidSMSConfigurationException('Invalid faraz_sms number_format.');
        }

        return $numberFormat;
    }

    /**
     * @param array<int|string, mixed> $parameters
     * @return array<string, string>
     * @throws InvalidSMSParameterException
     */
    protected function formatAttributes(array $parameters): array
    {
        $attributes = [];

        foreach ($parameters as $key => $value) {
            $attributes[(string) $key] = $this->formatAttributeValue($value);
        }

        return $attributes;
    }

    /**
     * @throws InvalidSMSParameterException
     */
    protected function formatAttributeValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value) || is_string($value)) {
            return (string) $value;
        }

        throw new InvalidSMSParameterException('FarazSMS pattern attributes must be scalar values.');
    }

    /**
     * @throws SendingSMSFailedException
     */
    protected function extractMessageId(array $responseJson): int
    {
        $data = $responseJson['data'] ?? null;
        $id = is_array($data) ? ($data['id'] ?? null) : $data;

        if (is_int($id) || (is_string($id) && preg_match('/^\d+$/', $id) === 1)) {
            return (int) $id;
        }

        $encoded = json_encode($responseJson, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        throw new SendingSMSFailedException(
            'Invalid response from FarazSMS: ' . (is_string($encoded) ? $encoded : ''),
        );
    }

    protected function extractErrorMessage(array $responseJson): string
    {
        $message = $this->flattenMessage($responseJson['message'] ?? $responseJson['messages'] ?? null);

        return $message !== '' ? $message : 'FarazSMS request failed.';
    }

    protected function flattenMessage(mixed $message): string
    {
        if (is_string($message)) {
            return trim($message);
        }

        if (is_int($message) || is_float($message)) {
            return trim((string) $message);
        }

        if (!is_array($message)) {
            return '';
        }

        $parts = [];

        foreach ($message as $value) {
            $flattened = $this->flattenMessage($value);

            if ($flattened !== '') {
                $parts[] = $flattened;
            }
        }

        return implode(' ', $parts);
    }
}
