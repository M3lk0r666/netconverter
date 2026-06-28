<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

/**
 * Registro de auditoría del diccionario de conocimiento.
 *
 * Inmutable — solo se puede crear, nunca actualizar ni eliminar.
 * Permite rastrear la evolución del conocimiento de conversión.
 *
 * @property int         $id
 * @property string      $entity_type
 * @property int         $entity_id
 * @property string      $action
 * @property string      $knowledge_version
 * @property string|null $changed_by
 * @property string|null $change_notes
 * @property array|null  $previous_data
 * @property string      $created_at
 */
class KnowledgeChangelog extends Model
{
    // Solo created_at — sin updated_at (registro inmutable)
    const UPDATED_AT = null;

    protected $fillable = [
        'entity_type',
        'entity_id',
        'action',
        'knowledge_version',
        'changed_by',
        'change_notes',
        'previous_data',
    ];

    protected $casts = [
        'previous_data' => 'array',
        'created_at'    => 'datetime',
    ];

    // ─── Constantes de tipo ───────────────────────────────────────

    const ENTITY_VENDOR_COMMAND      = 'vendor_command';
    const ENTITY_FEATURE_EQUIVALENCE = 'feature_equivalence';
    const ENTITY_CONVERSION_RULE     = 'conversion_rule';
    const ENTITY_RESTRICTION         = 'conversion_restriction';
    const ENTITY_OS_VERSION          = 'vendor_os_version';
    const ENTITY_MIGRATION_EXAMPLE   = 'migration_example';

    const ACTION_CREATE    = 'create';
    const ACTION_UPDATE    = 'update';
    const ACTION_DEPRECATE = 'deprecate';
    const ACTION_DELETE    = 'delete';

    // ─── Scopes ───────────────────────────────────────────────────

    public function scopeForEntity(Builder $query, string $type, int $id): Builder
    {
        return $query->where('entity_type', $type)->where('entity_id', $id);
    }

    public function scopeByVersion(Builder $query, string $version): Builder
    {
        return $query->where('knowledge_version', $version);
    }

    // ─── Factory methods ─────────────────────────────────────────

    /**
     * Registra la creación de una nueva entidad del diccionario.
     */
    public static function recordCreate(
        string  $entityType,
        int     $entityId,
        string  $knowledgeVersion = '1.0.0',
        ?string $changedBy   = null,
        ?string $changeNotes = null
    ): self {
        return static::create([
            'entity_type'       => $entityType,
            'entity_id'         => $entityId,
            'action'            => self::ACTION_CREATE,
            'knowledge_version' => $knowledgeVersion,
            'changed_by'        => $changedBy,
            'change_notes'      => $changeNotes,
            'previous_data'     => null,
        ]);
    }

    /**
     * Registra la actualización de una entidad, guardando el estado anterior.
     */
    public static function recordUpdate(
        string  $entityType,
        int     $entityId,
        array   $previousData,
        string  $knowledgeVersion = '1.0.0',
        ?string $changedBy   = null,
        ?string $changeNotes = null
    ): self {
        return static::create([
            'entity_type'       => $entityType,
            'entity_id'         => $entityId,
            'action'            => self::ACTION_UPDATE,
            'knowledge_version' => $knowledgeVersion,
            'changed_by'        => $changedBy,
            'change_notes'      => $changeNotes,
            'previous_data'     => $previousData,
        ]);
    }

    /**
     * Versión actual del catálogo de conocimiento.
     * Se obtiene del registro más reciente.
     */
    public static function currentVersion(): string
    {
        return static::latest('id')->value('knowledge_version') ?? '1.0.0';
    }

    /**
     * Historial de cambios de una entidad específica.
     */
    public static function historyFor(string $entityType, int $entityId): \Illuminate\Database\Eloquent\Collection
    {
        return static::forEntity($entityType, $entityId)
            ->latest('id')
            ->get();
    }
}
