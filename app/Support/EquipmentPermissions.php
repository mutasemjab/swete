<?php

namespace App\Support;

class EquipmentPermissions
{
    public const ALL = [
        'equipment.view',
        'equipment.categories.create', 'equipment.categories.edit', 'equipment.categories.delete',
        'equipment.subtypes.create', 'equipment.subtypes.edit', 'equipment.subtypes.delete',
        'equipment.manufacturers.create', 'equipment.manufacturers.edit', 'equipment.manufacturers.delete',
        'equipment.models.create', 'equipment.models.edit', 'equipment.models.delete',
        'equipment.units.create', 'equipment.units.edit', 'equipment.units.delete',
        'equipment.document_types.create', 'equipment.document_types.edit', 'equipment.document_types.delete',
        'equipment.documents.upload', 'equipment.documents.edit', 'equipment.documents.delete',
        'equipment.reading_limits.manage',
        'equipment.control_systems.create', 'equipment.control_systems.edit', 'equipment.control_systems.delete',
        'equipment.alarm_codes.create', 'equipment.alarm_codes.edit', 'equipment.alarm_codes.delete',
    ];

    // Thaer, Ahmad Al-Homran and Mohammad Al-Zaatreh's existing staff roles.
    public const EDITOR_ROLES = ['maintenance_staff', 'maintenance_manager', 'project_manager'];
}
