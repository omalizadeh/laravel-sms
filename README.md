# Laravel SMS Package

This is a laravel sms package with multi driver support. Supports laravel **v11.0+** and requires php **v8.3+**

> Star! :star: if you used and liked this package.

## Supported SMS Providers

- [Kavenegar](https://kavenegar.com)
- [SMS.ir](https://sms.ir)
- [FarazSMS](https://farazsms.com)
- [Signal](https://signalads.com)

## Installation & Configuration

Install using composer

```bash 
  composer require omalizadeh/laravel-sms
```

Publish config file

```bash
  php artisan vendor:publish --provider=Omalizadeh\SMS\Providers\SMSServiceProvider
```

## Usage

Single message:

```php
    use Omalizadeh\SMS\Facades\SMS;
    use Omalizadeh\SMS\Requests\SendSMSRequest;

    SMS::send(new SendSMSRequest('+989123456789', 'Hello!'));
```

Template message:

```php
    use Omalizadeh\SMS\Facades\SMS;
    use Omalizadeh\SMS\Requests\SendTemplateSMSRequest;

    SMS::sendTemplate(new SendTemplateSMSRequest('+989123456789', 'template_code', [
    'param1' => 'coupon',
    ]));
```

## FarazSMS

FarazSMS (IranPayamak) uses the official web service at `https://api.iranpayamak.com`. The driver authenticates with the `Api-Key` header. Create a key in the FarazSMS panel and set:

```dotenv
FARAZ_SMS_API_KEY=your-api-key
FARAZ_SMS_DEFAULT_FROM_NUMBER=90008361
FARAZ_SMS_NUMBER_FORMAT=english
```

`FARAZ_SMS_DEFAULT_FROM_NUMBER` is the sender line and must be digits. `FARAZ_SMS_NUMBER_FORMAT` is `english` or `persian`. Recipients can be `09xxxxxxxxx` or `+989xxxxxxxxx`; the driver submits `09xxxxxxxxx`.

Plain and bulk messages are sent with `POST /ws/v1/sms/simple`. Pattern messages are sent with `POST /ws/v1/sms/pattern`, using the pattern code from the panel. The returned message id is the FarazSMS send request id. A bulk send is one request, so every returned record uses that same id.

Official reference: [docs.farazsms.com](https://docs.farazsms.com).
