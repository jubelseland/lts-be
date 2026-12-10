<?php

namespace App\Services;

use App\DTOs\BtnCredentialMetadata;
use App\DTOs\PaymentRouteDecision;
use App\DTOs\PaymentRouteRequest;
use App\Enums\BtnCredentialOwnerType;
use App\Enums\DeploymentMode;
use App\Enums\PaymentRecipientRoute;
use App\Enums\PaymentRoutePurpose;
use App\Enums\PaymentRouteStatus;
use App\Models\FinanceBill;
use App\Models\PlatformSetting;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantBtnGiroDestination;

final class BtnPaymentRouteResolver
{
    public function __construct(private readonly DeploymentModePolicy $deploymentModePolicy) {}

    public function resolve(PaymentRouteRequest $request): PaymentRouteDecision
    {
        $setting = PlatformSetting::query()->find(1);
        $mode = $setting?->mode();

        if ($mode === null) {
            return $this->denied('deployment_mode_unconfigured');
        }

        $metadata = BtnCredentialMetadata::forMode($mode);

        if ($request->purpose === PaymentRoutePurpose::StudentInvoice) {
            return $this->resolveStudentInvoice($request, $mode, $metadata);
        }

        return $this->resolveTenantSubscription($request, $mode, $metadata);
    }

    private function resolveStudentInvoice(
        PaymentRouteRequest $request,
        DeploymentMode $mode,
        BtnCredentialMetadata $metadata,
    ): PaymentRouteDecision {
        if (! $request->payer instanceof Student || $request->studentBill === null) {
            return $this->denied('student_invoice_context_invalid');
        }

        $bill = $request->studentBill;
        $student = $request->payer;

        if ((string) $bill->student_id !== (string) $student->getKey()
            || (string) $student->tenant_id !== (string) $bill->tenant_id
            || (string) $request->invoiceTenantId !== (string) $bill->tenant_id
            || (string) $request->originatingTenantId !== (string) $bill->tenant_id
            || ! FinanceBill::query()->whereKey($bill->getKey())->where('tenant_id', $bill->tenant_id)->where('student_id', $student->getKey())->exists()
            || ! Student::query()->whereKey($student->getKey())->where('tenant_id', $bill->tenant_id)->exists()) {
            return $this->denied('cross_tenant_invoice');
        }

        if ($this->deploymentModePolicy->studentPaymentRecipientRoute($mode) === PaymentRecipientRoute::BankDefault) {
            return $this->allowed(
                $metadata->ownerType,
                $metadata->tenantId,
                $metadata->ownerKey,
                PaymentRecipientRoute::BankDefault,
                $this->deploymentModePolicy->bankDefaultCurrentAccountNo(),
            );
        }

        $tenant = Tenant::query()->whereKey($bill->tenant_id)->first();
        $destination = $tenant?->btnGiroDestination;

        if (! $destination instanceof TenantBtnGiroDestination
            || (string) $destination->tenant_id !== (string) $bill->tenant_id
            || blank($destination->account_number_encrypted)) {
            return $this->denied('tenant_giro_required');
        }

        return $this->allowed($metadata->ownerType, $metadata->tenantId, $metadata->ownerKey, PaymentRecipientRoute::TenantGiro, (string) $destination->account_number_encrypted, $destination->version);
    }

    private function resolveTenantSubscription(
        PaymentRouteRequest $request,
        DeploymentMode $mode,
        BtnCredentialMetadata $metadata,
    ): PaymentRouteDecision {
        if ($mode === DeploymentMode::DedicatedTenant) {
            return new PaymentRouteDecision(PaymentRouteStatus::NotSupported, null, null, null, null, null, null, 'subscription_free_in_dedicated_mode');
        }

        if (! $request->payer instanceof Tenant
            || (string) $request->payer->getKey() !== $request->invoiceTenantId
            || ! Tenant::query()->whereKey($request->payer->getKey())->exists()) {
            return $this->denied('tenant_subscription_context_invalid');
        }

        return $this->allowed(
            $metadata->ownerType,
            $metadata->tenantId,
            $metadata->ownerKey,
            PaymentRecipientRoute::BankDefault,
            $this->deploymentModePolicy->bankDefaultCurrentAccountNo(),
        );
    }

    private function allowed(
        BtnCredentialOwnerType $ownerType,
        ?string $ownerTenantId,
        string $ownerKey,
        PaymentRecipientRoute $route,
        string $currentAccountNo,
        ?int $destinationVersion = null,
    ): PaymentRouteDecision {
        return new PaymentRouteDecision(PaymentRouteStatus::Allowed, $ownerType, $ownerTenantId, $ownerKey, $route, $currentAccountNo, $destinationVersion);
    }

    private function denied(string $reason): PaymentRouteDecision
    {
        return new PaymentRouteDecision(PaymentRouteStatus::Denied, null, null, null, null, null, null, $reason);
    }
}
