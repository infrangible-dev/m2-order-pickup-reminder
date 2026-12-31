<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\OrderPickupReminder\Model;

use DateTime;
use Exception;
use FeWeDev\Base\Variables;
use Infrangible\OrderPickupReminder\Helper\Data;
use Infrangible\OrderPickupReminder\Model\ResourceModel\Pickup;
use IntlDateFormatter;
use Magento\Framework\App\Area;
use Magento\Framework\Mail\Template\TransportBuilderFactory;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\App\Emulation;

/**
 * Sends the mails about an order that waits for pickup, in the language of the store of the order.
 */
class Mail
{
    /**
     * @param TransportBuilderFactory $transportBuilderFactory
     * @param TimezoneInterface $timezone
     * @param Emulation $appEmulation
     * @param Data $reminderHelper
     * @param Pickup $pickupResource
     * @param Variables $variables
     */
    public function __construct(
        protected TransportBuilderFactory $transportBuilderFactory,
        protected TimezoneInterface $timezone,
        protected Emulation $appEmulation,
        protected Data $reminderHelper,
        protected Pickup $pickupResource,
        protected Variables $variables
    ) {
    }

    /**
     * Sends the mails of a stage: to the customer, and to the store if the order was not picked up.
     *
     * @param Order $order
     * @param string $stage
     * @param string $readyAt time of the last shipment
     *
     * @return void
     * @throws Exception
     */
    public function send(Order $order, string $stage, string $readyAt): void
    {
        $storeId = $this->variables->intValue($order->getStoreId());
        $location = $this->pickupResource->getLocation($this->variables->intValue($order->getId()));
        $variables = $this->getVariables($order, $readyAt, $location, $storeId);

        if ($stage === Data::STAGE_EXPIRED) {
            // the store comes first: without its mail, nobody would take care of the goods
            $email = $location[ 'email' ] ?? '';
            $recipients = $email === '' ? $this->reminderHelper->getRecipients($storeId) : [$email];

            if ($recipients !== []) {
                $this->sendMail($this->reminderHelper->getStoreTemplate($storeId), $recipients, $variables, $storeId);
            }
        }

        $this->sendMail(
            $this->reminderHelper->getTemplate($stage, $storeId),
            [$this->variables->stringValueOrDefault($order->getCustomerEmail())],
            $variables,
            $storeId
        );
    }

    /**
     * Sends a mail.
     *
     * @param string $template
     * @param string[] $recipients
     * @param array $variables
     * @param int $storeId
     *
     * @phpstan-param array<string, mixed> $variables
     *
     * @return void
     * @throws Exception
     */
    private function sendMail(string $template, array $recipients, array $variables, int $storeId): void
    {
        $transportBuilder = $this->transportBuilderFactory->create();

        $transportBuilder->setTemplateIdentifier($template);
        $transportBuilder->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $storeId]);
        $transportBuilder->setTemplateVars($variables);
        $transportBuilder->setFromByScope($this->reminderHelper->getSender($storeId), $storeId);

        foreach ($recipients as $recipient) {
            $transportBuilder->addTo($recipient);
        }

        $transportBuilder->getTransport()->sendMessage();
    }

    /**
     * Returns the variables of the templates, formatted for the store of the order.
     *
     * @param Order $order
     * @param string $readyAt
     * @param array $location
     * @param int $storeId
     *
     * @phpstan-param array<string, string> $location
     *
     * @return array
     * @phpstan-return array<string, mixed>
     * @throws Exception
     */
    private function getVariables(Order $order, string $readyAt, array $location, int $storeId): array
    {
        $this->appEmulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);

        try {
            $lastDate = new DateTime($readyAt);
            $lastDate->modify(sprintf('+%d days', $this->reminderHelper->getDays(Data::STAGE_EXPIRED, $storeId)));

            $city = trim(sprintf('%s %s', $location[ 'postcode' ] ?? '', $location[ 'city' ] ?? ''));

            return [
                'order'  => $order,
                'store'  => $order->getStore(),
                'pickup' => [
                    'customer_name'    => $order->getCustomerName(),
                    'ready_date'       => $this->formatDate(new DateTime($readyAt)),
                    'last_date'        => $this->formatDate($lastDate),
                    'location_name'    => $location[ 'name' ] ?? '',
                    'location_address' => implode(
                        ', ',
                        array_filter(
                            [$location[ 'street' ] ?? '', $city],
                            static fn (string $part): bool => $part !== ''
                        )
                    )
                ]
            ];
        } finally {
            $this->appEmulation->stopEnvironmentEmulation();
        }
    }

    /**
     * Returns a date in the format of the current store.
     *
     * @param DateTime $date
     *
     * @return string
     */
    private function formatDate(DateTime $date): string
    {
        return $this->timezone->formatDateTime($date, IntlDateFormatter::LONG, IntlDateFormatter::NONE);
    }
}
