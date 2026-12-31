<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\OrderPickupReminder\Console\Command;

use Infrangible\Task\Console\Command\Task;

/**
 * The command task:order_pickup_reminder, which sends the reminders that are due.
 */
class PickupReminder extends Task
{
    use \Infrangible\OrderPickupReminder\Traits\Task;

    /**
     * Returns the class of the script that runs the task.
     *
     * @return string
     */
    protected function getClassName(): string
    {
        return Script\PickupReminder::class;
    }

    /**
     * Returns the description of the command.
     *
     * @return string
     */
    protected function getCommandDescription(): string
    {
        return 'Send reminders of orders that wait for pickup';
    }
}
