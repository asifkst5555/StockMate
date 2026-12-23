<?php

namespace App\Services\Lifecycle;

use Illuminate\Http\JsonResponse;

final class LifecycleResult
{
    public function __construct(
        public readonly bool $success,
        public readonly int $statusCode,
        public readonly string $action,
        public readonly string $message,
        public readonly ?string $errorCode = null,
        public readonly array $data = [],
        public readonly array $dependencies = [],
        public readonly ?string $recommendedAction = null,
        public readonly bool $canDelete = false,
        public readonly bool $canArchive = false,
        public readonly bool $canRestore = false,
        public readonly bool $canVoid = false,
        public readonly bool $canReverse = false,
        public readonly ?int $auditLogId = null,
        public readonly ?int $approvalRequestId = null,
    ) {
    }

    public static function ok(
        string $action,
        string $message,
        array $data = [],
        ?int $auditLogId = null,
        int $statusCode = 200
    ): self {
        return new self(
            success: true,
            statusCode: $statusCode,
            action: $action,
            message: $message,
            data: $data,
            auditLogId: $auditLogId,
        );
    }

    public static function pendingApproval(
        string $action,
        string $message,
        int $approvalRequestId,
        array $data = []
    ): self {
        return new self(
            success: true,
            statusCode: 202,
            action: $action,
            message: $message,
            data: array_merge($data, [
                'pending_approval' => true,
                'approval_request_id' => $approvalRequestId,
            ]),
            approvalRequestId: $approvalRequestId,
        );
    }

    public static function blocked(
        string $action,
        string $message,
        string $errorCode = 'LIFECYCLE_ACTION_BLOCKED',
        int $statusCode = 422,
        array $dependencies = [],
        ?string $recommendedAction = null,
        array $flags = [],
        array $extraData = []
    ): self {
        return new self(
            success: false,
            statusCode: $statusCode,
            action: $action,
            message: $message,
            errorCode: $errorCode,
            data: $extraData,
            dependencies: $dependencies,
            recommendedAction: $recommendedAction,
            canDelete: (bool) ($flags['can_delete'] ?? false),
            canArchive: (bool) ($flags['can_archive'] ?? false),
            canRestore: (bool) ($flags['can_restore'] ?? false),
            canVoid: (bool) ($flags['can_void'] ?? false),
            canReverse: (bool) ($flags['can_reverse'] ?? false),
        );
    }

    public function toArray(): array
    {
        $payload = [
            'success' => $this->success,
            'message' => $this->message,
        ];

        if ($this->errorCode !== null) {
            $payload['error_code'] = $this->errorCode;
        }

        if ($this->success) {
            $data = $this->data;
            if ($this->auditLogId !== null) {
                $data['audit_log_id'] = $this->auditLogId;
            }
            if ($this->approvalRequestId !== null) {
                $data['approval_request_id'] = $this->approvalRequestId;
            }
            $payload['data'] = $data;

            return $payload;
        }

        $payload['data'] = array_merge([
            'action' => $this->action,
            'can_delete' => $this->canDelete,
            'can_archive' => $this->canArchive,
            'can_restore' => $this->canRestore,
            'can_void' => $this->canVoid,
            'can_reverse' => $this->canReverse,
            'dependencies' => $this->dependencies,
            'recommended_action' => $this->recommendedAction,
        ], $this->data);

        if ($this->recommendedAction === 'archive') {
            $payload['can_deactivate'] = true;
        }

        return $payload;
    }

    public function toJsonResponse(): JsonResponse
    {
        return response()->json($this->toArray(), $this->statusCode);
    }
}
