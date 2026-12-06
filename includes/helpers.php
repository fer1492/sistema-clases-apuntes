<?php

declare(strict_types=1);

const APUNTE_ESTADOS = ['borrador', 'revisar_luego', 'repasado'];
const APUNTE_ESTADOS_ETIQUETAS = [
    'borrador' => 'Borrador',
    'revisar_luego' => 'Revisar luego',
    'repasado' => 'Repasado',
];

const MATERIAL_TIPOS = ['pdf', 'imagen', 'documento', 'codigo', 'enlace', 'otro'];
const MATERIAL_TIPOS_ETIQUETAS = [
    'pdf' => 'PDF',
    'imagen' => 'Imagen',
    'documento' => 'Documento',
    'codigo' => 'Código',
    'enlace' => 'Enlace',
    'otro' => 'Otro',
];

const TAREA_PRIORIDADES = ['baja', 'media', 'alta'];
const TAREA_PRIORIDADES_ETIQUETAS = [
    'baja' => 'Baja',
    'media' => 'Media',
    'alta' => 'Alta',
];

const TAREA_ESTADOS = ['pendiente', 'en_progreso', 'completada'];
const TAREA_ESTADOS_ETIQUETAS = [
    'pendiente' => 'Pendiente',
    'en_progreso' => 'En progreso',
    'completada' => 'Completada',
];

function fecha_legible(?string $valor): string
{
    $valor = trim((string) $valor);

    if ($valor === '') {
        return '';
    }

    try {
        $dt = new DateTime($valor);
    } catch (Exception $e) {
        return $valor;
    }

    return $dt->format('d/m/Y');
}

function fecha_hora_legible(?string $valor): string
{
    $valor = trim((string) $valor);

    if ($valor === '') {
        return '';
    }

    try {
        $dt = new DateTime($valor);
    } catch (Exception $e) {
        return $valor;
    }

    return $dt->format('d/m/Y H:i');
}

function fecha_es_pasada(?string $valor): bool
{
    $valor = trim((string) $valor);

    if ($valor === '') {
        return false;
    }

    $ts = strtotime($valor);

    return $ts !== false && $ts < time();
}
