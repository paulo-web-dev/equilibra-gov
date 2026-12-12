<?php

namespace App\Enums;

/** What an audit entry records (audit_logs.action). */
enum AuditAction: string
{
    case TenantCreated = 'cliente_cadastrado';
    case TenantUpdated = 'cliente_alterado';
    case PlanChanged = 'plano_alterado';
    case UserInvited = 'convite_enviado';
    case InvitationResent = 'convite_reenviado';
    case InvitationAccepted = 'convite_aceito';
    case RoleChanged = 'perfil_alterado';
    case UserDeactivated = 'usuario_desativado';
    case UserReactivated = 'usuario_reativado';
    case ImpersonationStarted = 'ver_como_iniciado';
    case ImpersonationEnded = 'ver_como_encerrado';
    case PasswordReset = 'senha_redefinida';
    // Business module.
    case CompanyProfileUpdated = 'perfil_empresa_alterado';
    case ClaimStatusChanged = 'pleito_situacao_alterada';

    public function label(): string
    {
        return match ($this) {
            self::TenantCreated => 'Cliente cadastrado',
            self::TenantUpdated => 'Dados cadastrais alterados',
            self::PlanChanged => 'Plano ou assinatura alterados',
            self::UserInvited => 'Convite enviado',
            self::InvitationResent => 'Convite reenviado',
            self::InvitationAccepted => 'Convite aceito',
            self::RoleChanged => 'Perfil alterado',
            self::UserDeactivated => 'Usuário desativado',
            self::UserReactivated => 'Usuário reativado',
            self::ImpersonationStarted => '"Entrar como" iniciado',
            self::ImpersonationEnded => '"Entrar como" encerrado',
            self::PasswordReset => 'Senha redefinida',
            self::CompanyProfileUpdated => 'Perfil fiscal da empresa alterado',
            self::ClaimStatusChanged => 'Situação do pleito alterada',
        };
    }
}
