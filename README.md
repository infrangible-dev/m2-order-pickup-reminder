# Infrangible Pickup Reminders

Reminds customers by mail of orders that wait for them in a store, and reports the ones that nobody picked up in time.
It adds what the in-store pickup of Magento does not have.

## How it works

1. The store prepares the order and clicks **Notify Order is Ready for Pickup** in Magento. Magento creates the shipment
   and sends its mail to the customer. From then on, the days count.
2. After some days, by default 3, the customer gets a reminder.
3. When the customer picks up the order, the store clicks **Picked Up** in the order. No further mails are sent then.
4. After the pickup period, by default 7 days, the order counts as not picked up: the customer gets a mail, and the
   store gets one as well, so that the goods can be put back and the order can be refunded.

Every order gets each mail at most once. A mail that cannot be sent is tried again with the next run. All mails and the
pickup are added to the comments of the order, which are not visible to the customer.

Canceled and closed orders and orders on hold get no mails. The module does not cancel or refund orders itself.

## The mails

The mails are sent in the language of the store view of the order. The mails for the store go to the email address of
the pickup location (Stores > Inventory > Sources), or to the recipients of the settings if it has none. The templates
can be replaced under Marketing > Email Templates and use these variables:

| Variable                          | Content                                  |
|-----------------------------------|------------------------------------------|
| `{{var order.increment_id}}`      | Order number                             |
| `{{var pickup.customer_name}}`    | Name of the customer                     |
| `{{var pickup.ready_date}}`       | Day on which the order was ready         |
| `{{var pickup.last_date}}`        | Last day of the pickup period            |
| `{{var pickup.location_name}}`    | Name of the pickup location              |
| `{{var pickup.location_address}}` | Street, postcode and city                |

## Configuration

Stores > Configuration > Infrangible Solutions > Pickup Reminders, per store view. The module is disabled by default.

- **Orders From:** older orders get no mails. If the module is enabled without a date, the current day is set.
- **Shipping Methods:** by default the in-store pickup of Magento. Other methods work as well, the days count from the
  shipment then.
- **Remind After (Days)** and **Pickup Period (Days)**.
- The sender, the templates and the recipients of the mails for the store.

The button in the order has its own permission: Sales > Operations > Orders > Actions > Mark as Picked Up.

## Running

The cron job `task_order_pickup_reminder` runs every day at 8:15. The time can be changed under Stores > Configuration >
Tasks > Pickup Reminders. Infrangible Solutions > Tasks > Runs lists every run with its log.

To see which mails are due without sending them:

```bash
bin/magento task:order_pickup_reminder --console --test
```

`--store_code=<code>` limits a run to one store view.

## Requirements

- Magento Open Source or Adobe Commerce 2.4.6 or newer
- PHP 8.1 or newer

## Installation

```bash
composer require infrangible/m2-order-pickup-reminder
bin/magento module:enable Infrangible_OrderPickupReminder
bin/magento setup:upgrade
```

In production mode, also run `bin/magento setup:di:compile`.

## License

Infrangible Pickup Reminders is licensed under the MIT License - see the LICENSE file for details.
