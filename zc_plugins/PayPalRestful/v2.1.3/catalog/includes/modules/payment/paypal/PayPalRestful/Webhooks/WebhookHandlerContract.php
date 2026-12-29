<?php
/**
 * PayPal REST API Webhook Contract
 * This abstract class is the base for all configured webhook handler classes.
 *
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license https://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: lat9 2026 Mar 17 New in v2.2.1 $
 *
 * Last updated: v2.1.0
 */

namespace PayPalRestful\Webhooks;

use PayPalRestful\Api\PayPalRestfulApi;
use PayPalRestful\Common\Logger;

abstract class WebhookHandlerContract
{
    protected array $eventsHandled = [];

    protected WebhookObject $webhook;
    protected array $data;
    protected string $eventType;

    protected Logger $log;

    protected PayPalRestfulApi $ppr;
    protected \paypalr $paymentModule;


    public function __construct(WebhookObject $webhook)
    {
        $this->webhook = $webhook;
        $this->data = $this->webhook->getJsonBody();
        $this->eventType = $this->dataString('event_type');

        $this->log = new Logger();
    }

    /**
     * Fetch a nested value from the decoded webhook body using dot notation
     * (e.g. 'resource.amount.value'). Returns $default when any segment is
     * missing or not an array.
     */
    protected function dataValue(string $path, mixed $default = null): mixed
    {
        $value = $this->data;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return $default;
            }
            $value = $value[$key];
        }
        return $value;
    }

    /**
     * Fetch a nested value as a string, substituting $default for
     * missing or non-scalar values.
     */
    protected function dataString(string $path, string $default = ''): string
    {
        $value = $this->dataValue($path);
        return is_scalar($value) ? (string)$value : $default;
    }

    abstract public function action(): void;

    /**
     * Instantiate paypalr payment module, including its language string dependencies.
     *
     * Returns false (and logs why) when the module could not be loaded; callers must
     * stop there, since every handler relies on $this->paymentModule afterward.
     */
    protected function loadCorePaymentModuleAndLanguageStrings(): bool
    {
        require DIR_WS_CLASSES . 'payment.php';
        $payment_modules = new \payment ('paypalr');
        $selected_module = $payment_modules->selected_module ?? '';
        if ($selected_module === '' || !(($GLOBALS[$selected_module] ?? null) instanceof \paypalr)) {
            $this->log->write("\n\n---\nERROR: paypalr payment module could not be loaded; {$this->eventType} webhook not processed.\n\n");
            return false;
        }
        $this->paymentModule = $GLOBALS[$selected_module];
        return true;
    }

    /**
     * Call this before making API calls if needed by the webhook
     * It will grab the active merchant credentials and instantiate the API class object.
     */
    protected function getApiAndCredentials(): bool
    {
        if (!empty($this->ppr)) {
            return true;
        }

        [$client_id, $secret] = \paypalr::getEnvironmentInfo();
        if ($client_id !== '' && $secret !== '') {
            $this->ppr = new PayPalRestfulApi(zen_config('MODULE_PAYMENT_PAYPALR_SERVER'), $client_id, $secret);
            return true;
        }

        return false;
    }

    /**
     * Determine whether the selected class should respond.
     * In the case of PayPal webhooks, we currently just check whether the selected class
     * has the EventType registered as a property (it should, because filename is based on event name).
     * Other checks could be added by overriding this function.
     */
    public function eventTypeIsSupported(): bool
    {
        if (!empty($this->eventsHandled) && \in_array($this->eventType, $this->eventsHandled, true)) {
            return true;
        }

        $this->log->write('WARNING: ' . __CLASS__ . ' does not support requested action: [' . $this->eventType . ']');
        return false;
    }

    public function getEventType(): string
    {
        return $this->eventType;
    }

}
