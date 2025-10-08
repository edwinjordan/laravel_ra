<?php

namespace App\Contracts\Authentication\Exceptions;

/**
 * Exception for authentication flow errors
 */
interface AuthenticationFlowExceptionInterface extends AuthenticationExceptionInterface
{
    /**
     * Get the current authentication state
     */
    public function getAuthenticationState(): string;

    /**
     * Get expected state
     */
    public function getExpectedState(): string;

    /**
     * Get flow step where error occurred
     */
    public function getFlowStep(): string;
}