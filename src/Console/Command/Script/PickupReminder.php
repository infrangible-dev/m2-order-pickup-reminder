<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\OrderPickupReminder\Console\Command\Script;

use Infrangible\Task\Console\Command\Script\Task;

/**
 * Runs the task on the console.
 */
class PickupReminder extends Task
{
    use \Infrangible\OrderPickupReminder\Traits\Task;
}
