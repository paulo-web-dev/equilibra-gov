<?php

namespace App\Enums;

/**
 * Profile of a user. The super admin is the platform's (no tenant: registers
 * clients, plans and the global parameters); the other three belong to a
 * client and define what the user does in it.
 */
enum UserRole: string
{
    /** Platform: clients, plans, global parameters, "entrar como". No tenant. */
    case SuperAdmin = 'super_admin';

    /** Client manager: everything an analyst does, plus users and "Meu órgão". */
    case Manager = 'gestor';

    /** Uploads documents, reviews drafts and runs the analyses. */
    case Analyst = 'analista';

    /** Read only: dashboards, contracts, documents and reports. */
    case Reader = 'leitor';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super administrador',
            self::Manager => 'Gestor',
            self::Analyst => 'Analista',
            self::Reader => 'Leitor',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Administra a plataforma: clientes, planos e parâmetros globais.',
            self::Manager => 'Faz tudo o que o analista faz e administra os usuários do órgão.',
            self::Analyst => 'Envia documentos, confere os rascunhos e roda as análises.',
            self::Reader => 'Só consulta: painel, contratos, documentos e relatórios.',
        };
    }

    /** Profiles a client manager can give (never the platform's). */
    public static function tenantRoles(): array
    {
        return [self::Manager, self::Analyst, self::Reader];
    }

    /** Changes data of the client (upload, review, analysis). */
    public function writesTenantData(): bool
    {
        return $this === self::Manager || $this === self::Analyst;
    }
}
