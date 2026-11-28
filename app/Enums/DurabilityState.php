<?php

namespace App\Enums;

enum DurabilityState: string
{
    case VERIFIED_HARDWARE_DURABLE = 'verified_hardware_durable';
    case BEST_EFFORT_JOURNALING_DEPENDENT = 'best_effort_journaling_dependent';
    case FATAL_IO_FAILURE = 'fatal_io_failure';
}
