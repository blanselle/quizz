<?php

namespace App\Enum;

enum ProviderFileStatus: string
{
    case Uploaded = 'uploaded';
    case Deleted = 'deleted';
    case DeleteFailed = 'delete_failed';
}
