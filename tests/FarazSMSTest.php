<?php

namespace Omalizadeh\SMS\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Omalizadeh\SMS\Drivers\FarazSMS\FarazSMS;
use Omalizadeh\SMS\Exceptions\InvalidSMSConfigurationException;
use Omalizadeh\SMS\Exceptions\InvalidSMSParameterException;
use Omalizadeh\SMS\Exceptions\SendingSMSFailedException;
use Omalizadeh\SMS\Requests\SendBulkSMSRequest;
use Omalizadeh\SMS\Requests\SendSMSRequest;
use Omalizadeh\SMS\Requests\SendTemplateSMSRequest;

class FarazSMSTest extends TestCase
{
    private const SIMPLE_URL = 'https://api.iranpayamak.com/ws/v1/sms/simple';

    private const PATTERN_URL = 'https://api.iranpayamak.com/ws/v1/sms/pattern';

    protected FarazSMS $farazSMS;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sms.faraz_sms.api_key' => 'test_api_key',
            'sms.faraz_sms.default_from_number' => '90008361',
            'sms.faraz_sms.number_format' => 'english',
        ]);

        $this->farazSMS = new FarazSMS(config('sms.faraz_sms'));
    }

    public function test_sms_can_be_sent_successfully_by_faraz_driver(): void
    {
        Http::fake([
            self::SIMPLE_URL => Http::response([
                'status' => 'success',
                'data' => [
                    'id' => 1123544244,
                    'type' => 'simple',
                    'status' => 'in-queue',
                ],
                'message' => '',
            ]),
        ]);

        $response = $this->farazSMS->send(
            new SendSMSRequest(
                '+989123456789',
                'Test message',
                '2191307530',
            ),
        );

        $this->assertEquals(1123544244, $response->getMessageId());
        $this->assertNull($response->getCost());

        Http::assertSent(function (Request $request) {
            return $request->url() === self::SIMPLE_URL
                && $request->hasHeader('Api-Key', 'test_api_key')
                && !$request->hasHeader('Authorization')
                && $request['text'] === 'Test message'
                && $request['recipients'] === ['09123456789']
                && $request['line_number'] === '2191307530'
                && $request['number_format'] === 'english'
                && !isset($request['sending_type'])
                && !isset($request['from_number']);
        });
    }

    public function test_bulk_sms_uses_one_send_request_id(): void
    {
        Http::fake([
            self::SIMPLE_URL => Http::response([
                'status' => 'success',
                'data' => [
                    'id' => 556677,
                ],
                'message' => '',
            ]),
        ]);

        $response = $this->farazSMS->sendBulk(
            new SendBulkSMSRequest(
                ['09120000000', '+989133333333', '9124444444'],
                'Bulk message',
            ),
        );

        $this->assertSame('556677', $response->getBulkId());
        $this->assertNull($response->getTotalCost());
        $this->assertCount(3, $response->getRecords());
        $this->assertEquals(556677, $response->getRecords()[0]->getMessageId());
        $this->assertEquals(556677, $response->getRecords()[2]->getMessageId());

        Http::assertSent(function (Request $request) {
            return $request->url() === self::SIMPLE_URL
                && $request->hasHeader('Api-Key', 'test_api_key')
                && $request['text'] === 'Bulk message'
                && $request['recipients'] === ['09120000000', '09133333333', '09124444444']
                && $request['line_number'] === '90008361'
                && $request['number_format'] === 'english';
        });
    }

    public function test_template_sms_can_be_sent_successfully(): void
    {
        Http::fake([
            self::PATTERN_URL => Http::response([
                'status' => 'success',
                'data' => [
                    'id' => 89545112,
                    'type' => 'pattern',
                    'status' => 'in-queue',
                ],
                'message' => '',
                'warnings' => [
                    [
                        'code' => 'service_pattern_on_non_service_line',
                        'message' => 'Use a service line.',
                    ],
                ],
            ], 201),
        ]);

        $response = $this->farazSMS->sendTemplate(
            new SendTemplateSMSRequest(
                '09120000000',
                'SJ3FgPrE0C',
                [
                    'var1' => '1',
                    'var2' => 2,
                ],
                '50002178584000',
            ),
        );

        $this->assertEquals(89545112, $response->getMessageId());

        Http::assertSent(function (Request $request) {
            return $request->url() === self::PATTERN_URL
                && $request->hasHeader('Api-Key', 'test_api_key')
                && $request->hasHeader('Content-Type', 'application/json')
                && $request->hasHeader('Accept', 'application/json')
                && $request['code'] === 'SJ3FgPrE0C'
                && $request['recipient'] === '09120000000'
                && $request['attributes'] === [
                    'var1' => '1',
                    'var2' => '2',
                ]
                && $request['line_number'] === '50002178584000'
                && $request['number_format'] === 'english';
        });
    }

    public function test_numeric_send_request_id_is_accepted(): void
    {
        Http::fake([
            self::SIMPLE_URL => Http::response([
                'status' => 'success',
                'data' => 42,
                'message' => '',
            ]),
        ]);

        $response = $this->farazSMS->send(
            new SendSMSRequest(
                '09120000000',
                'Test message',
            ),
        );

        $this->assertEquals(42, $response->getMessageId());
    }

    public function test_sms_can_get_failed_successfully(): void
    {
        Http::fake([
            self::SIMPLE_URL => Http::response([
                'status' => 'error',
                'data' => null,
                'message' => 'اطلاعات وارد شده صحیح نمی باشد',
            ], 400),
        ]);

        try {
            $this->farazSMS->send(
                new SendSMSRequest(
                    '+989123456789',
                    'Test message',
                    '2191307530',
                ),
            );
            $this->fail('Expected SendingSMSFailedException was not thrown.');
        } catch (SendingSMSFailedException $exception) {
            $this->assertSame('اطلاعات وارد شده صحیح نمی باشد', $exception->getMessage());
            $this->assertSame(400, $exception->getCode());
        }

        Http::assertSent(function (Request $request) {
            return $request->url() === self::SIMPLE_URL
                && $request->hasHeader('Api-Key', 'test_api_key')
                && $request['recipients'] === ['09123456789']
                && $request['line_number'] === '2191307530';
        });
    }

    public function test_validation_messages_are_flattened(): void
    {
        Http::fake([
            self::PATTERN_URL => Http::response([
                'status' => 'error',
                'data' => null,
                'messages' => [
                    'recipient' => ['شماره گیرنده نامعتبر است'],
                ],
            ], 422),
        ]);

        $this->expectException(SendingSMSFailedException::class);
        $this->expectExceptionMessage('شماره گیرنده نامعتبر است');
        $this->expectExceptionCode(422);

        $this->farazSMS->sendTemplate(
            new SendTemplateSMSRequest(
                '09120000000',
                'SJ3FgPrE0C',
                [
                    'code' => '1234',
                ],
            ),
        );
    }

    public function test_non_json_response_is_rejected(): void
    {
        Http::fake([
            self::SIMPLE_URL => Http::response('<html>Service Unavailable</html>', 503),
        ]);

        $this->expectException(SendingSMSFailedException::class);
        $this->expectExceptionMessage('Invalid response from FarazSMS: <html>Service Unavailable</html>');
        $this->expectExceptionCode(503);

        $this->farazSMS->send(
            new SendSMSRequest(
                '09120000000',
                'Test message',
            ),
        );
    }

    public function test_missing_line_number_leads_to_exception(): void
    {
        config([
            'sms.faraz_sms.default_from_number' => '',
        ]);

        $driver = new FarazSMS(config('sms.faraz_sms'));

        $this->expectException(InvalidSMSConfigurationException::class);
        $this->expectExceptionMessage('Invalid faraz_sms line number.');

        $driver->send(
            new SendSMSRequest(
                '09120000000',
                'Test message',
            ),
        );
    }

    public function test_invalid_response_structure_exception(): void
    {
        $this->expectException(SendingSMSFailedException::class);
        $this->expectExceptionMessage('Invalid response from FarazSMS: {"unexpected":"error"}');

        Http::fake([
            self::SIMPLE_URL => Http::response([
                'unexpected' => 'error',
            ]),
        ]);

        $this->farazSMS->send(
            new SendSMSRequest(
                '09120000000',
                'Test message',
            ),
        );
    }

    public function test_success_response_without_send_request_id_is_rejected(): void
    {
        Http::fake([
            self::SIMPLE_URL => Http::response([
                'status' => 'success',
                'data' => [
                    'status' => 'in-queue',
                ],
                'message' => '',
            ]),
        ]);

        $this->expectException(SendingSMSFailedException::class);
        $this->expectExceptionMessage('Invalid response from FarazSMS:');

        $this->farazSMS->send(
            new SendSMSRequest(
                '09120000000',
                'Test message',
            ),
        );
    }

    public function test_missing_api_key_leads_to_exception(): void
    {
        Http::fake();

        config([
            'sms.faraz_sms.api_key' => '',
        ]);

        $driver = new FarazSMS(config('sms.faraz_sms'));

        try {
            $driver->send(
                new SendSMSRequest(
                    '09120000000',
                    'Test message',
                ),
            );
            $this->fail('Expected InvalidSMSConfigurationException was not thrown.');
        } catch (InvalidSMSConfigurationException $exception) {
            $this->assertSame('Invalid faraz_sms api_key.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_invalid_number_format_leads_to_exception(): void
    {
        config([
            'sms.faraz_sms.number_format' => 'en',
        ]);

        $driver = new FarazSMS(config('sms.faraz_sms'));

        $this->expectException(InvalidSMSConfigurationException::class);
        $this->expectExceptionMessage('Invalid faraz_sms number_format.');

        $driver->send(
            new SendSMSRequest(
                '09120000000',
                'Test message',
            ),
        );
    }

    public function test_invalid_recipient_leads_to_exception(): void
    {
        Http::fake();

        $this->expectException(InvalidSMSParameterException::class);
        $this->expectExceptionMessage('FarazSMS recipient must be an Iranian mobile number in 09xxxxxxxxx format.');

        $this->farazSMS->send(
            new SendSMSRequest(
                '+14155552671',
                'Test message',
            ),
        );
    }

    public function test_empty_bulk_recipients_lead_to_exception(): void
    {
        $this->expectException(InvalidSMSParameterException::class);
        $this->expectExceptionMessage('FarazSMS bulk sms phone numbers can not be empty.');

        $this->farazSMS->sendBulk(
            new SendBulkSMSRequest(
                [],
                'Bulk message',
            ),
        );
    }

    public function test_invalid_line_number_leads_to_exception(): void
    {
        $this->expectException(InvalidSMSParameterException::class);
        $this->expectExceptionMessage('FarazSMS line number must contain digits only.');

        $this->farazSMS->send(
            new SendSMSRequest(
                '09120000000',
                'Test message',
                '+983000505',
            ),
        );
    }

    public function test_persian_number_format_is_sent(): void
    {
        config([
            'sms.faraz_sms.number_format' => 'persian',
        ]);

        $driver = new FarazSMS(config('sms.faraz_sms'));

        Http::fake([
            self::SIMPLE_URL => Http::response([
                'status' => 'success',
                'data' => [
                    'id' => '77',
                ],
                'message' => '',
            ]),
        ]);

        $response = $driver->send(
            new SendSMSRequest(
                '00989120000000',
                'سلام',
            ),
        );

        $this->assertEquals(77, $response->getMessageId());

        Http::assertSent(function (Request $request) {
            return $request['recipients'] === ['09120000000']
                && $request['number_format'] === 'persian'
                && $request['line_number'] === '90008361';
        });
    }

    public function test_sending_urls_use_the_official_web_service(): void
    {
        $this->assertSame(self::SIMPLE_URL, $this->farazSMS->getSMSSendingURL());
        $this->assertSame(self::SIMPLE_URL, $this->farazSMS->getBulkSMSSendingURL());
        $this->assertSame(self::PATTERN_URL, $this->farazSMS->getTemplateSMSSendingURL());
    }
}
