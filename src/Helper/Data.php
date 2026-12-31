<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\OrderPickupReminder\Helper;

use DateTime;
use DateTimeZone;
use Exception;
use FeWeDev\Base\Variables;
use Infrangible\Core\Helper\Stores;

/**
 * Settings of the pickup reminders.
 */
class Data
{
    /** The customer is reminded of the order. */
    public const STAGE_REMINDER = 'reminder';

    /** The order was not picked up in time. */
    public const STAGE_EXPIRED = 'expired';

    private const CONFIG_PATH = 'infrangible_orderpickupreminder/';

    /**
     * @param Stores $storeHelper
     * @param Variables $variables
     */
    public function __construct(protected Stores $storeHelper, protected Variables $variables)
    {
    }

    /**
     * Tells whether the mails are enabled in the store.
     *
     * @param int $storeId
     *
     * @return bool
     */
    public function isEnabled(int $storeId): bool
    {
        return $this->storeHelper->getStoreConfigFlag(self::CONFIG_PATH . 'general/enabled', false, $storeId);
    }

    /**
     * Tells whether Magento sends mails in the store.
     *
     * Magento reads this setting in the scope of the current store, which is the default one while the task runs.
     *
     * @param int $storeId
     *
     * @return bool
     */
    public function isMailEnabled(int $storeId): bool
    {
        return ! $this->storeHelper->getDefaultConfigFlag('system/smtp/disable') &&
            ! $this->storeHelper->getStoreConfigFlag('system/smtp/disable', false, $storeId);
    }

    /**
     * Returns the beginning of the first day whose orders get a mail, in UTC, or null without a valid date.
     *
     * @param int $storeId
     *
     * @return string|null
     */
    public function getOrdersFrom(int $storeId): ?string
    {
        $value = $this->getValue('general/orders_from', $storeId);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $timezone = $this->variables->stringValue(
            $this->storeHelper->getStoreConfig('general/locale/timezone', 'UTC', false, $storeId)
        );

        try {
            $date = new DateTime($value, new DateTimeZone($timezone));
        } catch (Exception) {
            return null;
        }

        $date->setTimezone(new DateTimeZone('UTC'));

        return $date->format('Y-m-d H:i:s');
    }

    /**
     * Returns the codes of the shipping methods whose orders are picked up.
     *
     * @param int $storeId
     *
     * @return string[]
     */
    public function getShippingMethods(int $storeId): array
    {
        return array_values(
            array_filter(
                $this->storeHelper->getExplodedConfigValues(
                    self::CONFIG_PATH . 'general/shipping_methods',
                    ',',
                    $storeId
                ),
                static fn (string $value): bool => $value !== ''
            )
        );
    }

    /**
     * Returns the sender of the mails, one of the store email addresses.
     *
     * @param int $storeId
     *
     * @return string
     */
    public function getSender(int $storeId): string
    {
        $sender = $this->getValue('general/sender', $storeId);

        return $sender === '' ? 'general' : $sender;
    }

    /**
     * Returns the number of days between the shipment and a mail.
     *
     * @param string $stage one of the constants of the stages
     * @param int $storeId
     *
     * @return int
     */
    public function getDays(string $stage, int $storeId): int
    {
        return (int)$this->getValue($stage . '/days', $storeId);
    }

    /**
     * Returns the template of a mail to the customer.
     *
     * @param string $stage one of the constants of the stages
     * @param int $storeId
     *
     * @return string
     */
    public function getTemplate(string $stage, int $storeId): string
    {
        return $this->getValue($stage . '/template', $storeId);
    }

    /**
     * Returns the template of the mail to the store.
     *
     * @param int $storeId
     *
     * @return string
     */
    public function getStoreTemplate(int $storeId): string
    {
        return $this->getValue(self::STAGE_EXPIRED . '/store_template', $storeId);
    }

    /**
     * Returns the recipients of the mail to the store, if the pickup location has no email address.
     *
     * @param int $storeId
     *
     * @return string[]
     */
    public function getRecipients(int $storeId): array
    {
        $recipients = preg_split(
            '/[\s,;]+/',
            $this->getValue(self::STAGE_EXPIRED . '/recipients', $storeId),
            -1,
            PREG_SPLIT_NO_EMPTY
        );

        return $recipients === false ? [] : $recipients;
    }

    /**
     * Returns a setting as string.
     *
     * @param string $path
     * @param int $storeId
     *
     * @return string
     */
    private function getValue(string $path, int $storeId): string
    {
        return trim(
            $this->variables->stringValue(
                $this->storeHelper->getStoreConfig(self::CONFIG_PATH . $path, '', false, $storeId)
            )
        );
    }
}
