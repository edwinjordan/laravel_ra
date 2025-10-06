<?php
use SocialiteProviders\Manager\SocialiteWasCalled;
use App\Services\ZitadelProvider;

class EventServiceProvider
{
    protected $listen = [
        SocialiteWasCalled::class => [
            ZitadelProvider::class.'@handle',
        ],
    ];
}
