<?php

namespace App\Enum;

enum GenerationStatus: string
{
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
}
