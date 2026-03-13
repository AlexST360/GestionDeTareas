# Permisos y reglas — Sistema Fuentes Bro (snapshot)

Fecha: 2025-12-23

## Roles
- 1 = Admin
- 2 = Líder
- 3 = Usuario

## Acceso a módulos (menú / rutas)
- Admin:
  - Ve: Tareas, Usuarios, Catálogos
- Líder:
  - Ve: Tareas, Catálogos
- Usuario:
  - Ve: Tareas

Archivos clave:
- views/layouts/header.php (menú lateral)
- app/helpers/acl.php (require_role)
- app/helpers/auth.php (require_login)

## Reglas de visibilidad de tareas
Fuente: app/controllers/TareasController.php
- Admin (rol 1): ve todas
- Usuario (rol 3): ve tareas si:
  - asignado_a = mi id
  - o es participante (tarea_participantes)
- Líder (rol 2): ve tareas si:
  - asignado_a = mi id
  - o asignado_a pertenece a mi equipo (usuarios.leader_id = mi id)
  - o algún participante es yo o alguien de mi equipo

## Reglas de asignación (formulario)
Fuente: usuarios_asignables() en TareasController.php
- Admin: puede asignar a cualquier usuario
- Líder: actualmente puede asignar a cualquier usuario (modo “rápido”)

## Participantes
- Se guardan en tabla pivote: tarea_participantes(tarea_id, usuario_id)
- En create/edit se carga participantes_actuales para marcar selected
- En store/update se usa tarea_participantes_set()
