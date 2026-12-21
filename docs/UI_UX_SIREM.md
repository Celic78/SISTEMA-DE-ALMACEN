# Diseño UI/UX de SIRE-M

**Estado:** especificación vigente del proyecto.  
**Producto:** Sistema de Reportes Escolares y Mantenimiento (SIRE-M).  
**Alcance:** portal público, acceso, paneles de Coordinación, técnico, almacén y personal solicitante.

Esta especificación toma como base las pantallas y rutas que existen en el repositorio. Las ideas de versiones anteriores que no estén implementadas se identifican como futuras o históricas; no se describen como funciones disponibles.

## 1. Problema y objetivos de UX

El personal necesita reportar fallas en instalaciones y mobiliario, conocer el avance de sus solicitudes y coordinar su atención. Coordinación necesita priorizar y asignar trabajo; el personal técnico necesita registrar atención y materiales; Almacén necesita controlar requisiciones y existencias.

La interfaz busca que cada rol encuentre su siguiente acción con pocos pasos, reciba una respuesta comprensible después de guardar o fallar una operación y pueda consultar el estado sin depender de instrucciones del equipo desarrollador.

### Criterios de experiencia

- Mostrar acciones y datos según el rol autorizado.
- Mantener navegación, colores, títulos y mensajes coherentes entre módulos.
- Usar lenguaje operativo directo: qué ocurrió, qué puede hacerse y cuál es el siguiente paso.
- Conservar los datos capturados cuando la validación rechace un formulario.
- Reorganizar la navegación, formularios y tablas para móvil sin ocultar funciones.
- Proteger historia y permisos: un usuario ve solo los registros que le corresponden, salvo el rol de coordinación.

## 2. Usuarios, necesidades y tareas

| Perfil | Necesidades principales | Tareas frecuentes |
| --- | --- | --- |
| Personal solicitante (incluye personal docente, intendencia y jardinería) | Informar una falla, adjuntar evidencia y entender el avance. | Activar cuenta; iniciar sesión; crear reporte; consultar sus reportes; revisar estado, ubicación y seguimiento. |
| Coordinación / superadministración | Mantener cuentas y catálogo; organizar incidencias y supervisar el sistema. | Pre-registrar personal; revisar reportes; asignar o cambiar técnico; revisar actividad; mantener edificios/espacios; consultar inventario y requisiciones; exportar reportes disponibles. |
| Técnico | Atender órdenes asignadas, registrar avances y pedir insumos o herramientas. | Consultar órdenes propias; revisar instrucciones y ubicación; actualizar estado; estimar tiempo; solicitar material; registrar avance y cierre con evidencia. |
| Almacén | Mantener existencias y registrar entradas, entregas y movimientos. | Buscar material; registrar entrada/salida; revisar requisiciones pendientes y recogidas; despachar o registrar recolección; consultar historial de movimientos y exportar. |

### Problemas que resuelve

1. Los reportes dispersos dificultan conocer responsable, estado y seguimiento.
2. La ubicación institucional debe quedar normalizada para asignar y analizar incidencias.
3. La solicitud de materiales requiere coordinación entre técnico y almacén y trazabilidad de la entrega.
4. Las cuentas y permisos deben estar limitados al personal previamente autorizado.
5. El historial de acciones e inventario debe poder consultarse sin alterar registros anteriores.

## 3. Mapa de navegación vigente

```mermaid
flowchart TD
    H[Inicio público] --> S[Iniciar sesión]
    S --> R[Registro / activar cuenta]
    S --> P[Recuperar acceso]
    S --> D[Panel según rol]
    D --> C[Crear reporte]
    D --> M[Mis reportes]
    D --> CO[Coordinación]
    D --> T[Órdenes del técnico]
    D --> A[Almacén]
    CO --> I[Incidencias]
    CO --> Q[Cuadrillas y asignaciones]
    CO --> F[Perfiles / cuentas]
    CO --> E[Edificios y espacios]
    CO --> V[Inventario y movimientos]
    CO --> X[Actividad e historial]
    T --> O[Detalle de orden]
    O --> N[Requisición de material]
    A --> ST[Inventario / entradas y salidas]
    A --> RE[Requisiciones]
    A --> HI[Historial de movimientos]
```

### Rutas de referencia del código

| Sección | Rutas / nombres actuales |
| --- | --- |
| Portal y acceso | `/`, `/servicios`, `/login`, `/registro`, `/recuperar`, `/restablecer` |
| Panel | `/panel` (`dashboard`) y redirección según perfil |
| Reportes del personal | `/reportes/crear`, `/reportes`, `/reportes/estado`, `POST /reportes` |
| Coordinación | `/coordinacion`, `/coordinacion/reportes-incidencias`, `/coordinacion/actividad`, `/coordinacion/historial` |
| Perfiles y catálogo | `/coordinacion/registro`, `/coordinacion/cuadrillas`, `/coordinacion/ubicaciones`, `/coordinacion/espacios/{espacio}/bienes` |
| Técnico | `/cuadrillas`, `POST /tecnico/actualizar-orden`, `POST /tecnico/estimar` |
| Almacén | `/almacen`, `/almacen/movimientos`, `/almacen/requisiciones` |

La lista es una guía de navegación; `routes/web.php` es la fuente de verdad de contratos. No usar rutas históricas del manual SIMIC como si fueran rutas activas.

## 4. Flujos principales

### 4.1 Activación e inicio de sesión

1. Coordinación registra correo y rol permitido.
2. La persona abre **Registrarse**, escribe el correo autorizado y verifica el código recibido.
3. Define su contraseña y entra al panel correspondiente al rol.
4. Si falla la validación, el sistema muestra el error y conserva los campos que se pueden reutilizar.

### 4.2 Creación y consulta de un reporte

1. La persona abre **Nuevo reporte**.
2. Selecciona edificio y espacio; las opciones dependientes corresponden al catálogo activo.
3. Registra categoría, detalle y evidencia fotográfica si aplica.
4. Revisa la información y envía el formulario.
5. Recibe confirmación o errores corregibles y consulta el reporte en **Mis reportes**.

### 4.3 Asignación y atención

1. Coordinación encuentra una incidencia y selecciona técnico.
2. La orden aparece en la vista de asignaciones/en proceso y en las órdenes del técnico asignado.
3. El técnico revisa datos, registra avances y solicita material cuando lo necesita.
4. Almacén ve la requisición, registra despacho/recolección y el movimiento relacionado.
5. El técnico registra el cierre y su evidencia; Coordinación y solicitante consultan el resultado según permisos.

### 4.4 Búsqueda y exportación

1. La persona abre historial, incidencias, inventario o movimientos.
2. Aplica búsqueda/filtros disponibles y revisa el alcance del resultado.
3. Usa la acción de exportación de esa pantalla cuando esté disponible; el archivo conserva los filtros admitidos por el módulo.

## 5. Wireframes funcionales

Los esquemas definen orden y prioridad, no sustituyen la apariencia implementada. En móvil los paneles se apilan y las tablas usan desplazamiento contenido o una presentación equivalente.

### 5.1 Inicio de sesión

```text
┌ SIRE-M / volver ─────────────────────────────────────┐
│ Bienvenido al portal │ [Iniciar sesión] [Registrarse] │
│ Ayuda de acceso      │ Correo                         │
│                      │ Contraseña         [Mostrar]   │
│                      │ ¿Olvidaste tu contraseña?      │
│                      │ [Entrar]                       │
│                      │ Estado/error de formulario     │
└──────────────────────┴────────────────────────────────┘
```

### 5.2 Panel inicial por rol

```text
┌ Menú / identidad ─────┬ Perfil + tema ────────────────┐
│ Inicio                │ Título y resumen del rol       │
│ Reportes              │ [Indicador] [Indicador]        │
│ Inventario*           │ [Actividad o pendientes]       │
│ Historial*            │ [Acceso frecuente]             │
│ Cerrar sesión         │                                 │
└───────────────────────┴─────────────────────────────────┘
* Solo si corresponde al rol.
```

### 5.3 Formulario de reporte

```text
Nuevo reporte · paso 1 de 3
[Ubicación: edificio / espacio]
[Bien relacionado (opcional)]
[Continuar]

Paso 2: descripción y categoría
Paso 3: evidencia y revisión
[Atrás] [Siguiente / Enviar reporte]
```

### 5.4 Incidencias de Coordinación

```text
Incidencias · [Buscar] [Estado] [Prioridad]
[Pendientes] [Asignaciones] [En proceso] [Terminadas]
┌ Folio / lugar / resumen ─ estado ─ técnico ─ acciones ┐
│ Detalle claro y evidencia                             │
│ [Abrir] [Asignar o cambiar técnico]                  │
└───────────────────────────────────────────────────────┘
```

### 5.5 Técnico y almacén

```text
Técnico: Órdenes propias → detalle → avances/material/cierre
Almacén: Inventario → buscar y filtrar → entrada/salida
         Requisiciones → pendientes/recogidas → historial/exportar
```

## 6. Guía visual vigente

Tokens tomados de `public/mantresc.css`; el CSS activo es la fuente final para los valores implementados.

| Token | Claro | Oscuro | Uso |
| --- | --- | --- | --- |
| Fondo | `#f3f6f7` mezclado con salvia | `#01161e` | Lienzo |
| Superficie | `#ffffff` | `#124559` mezclado con `#01161e` | Tarjetas y paneles |
| Texto principal | `#01161e` | `#eff6e0` | Títulos y contenido |
| Texto secundario | `#124559` | `#aec3b0` | Metadatos y ayuda |
| Acción / enlace | `#124559` | `#aec3b0` | Botón primario y acento |
| Borde | Mezcla de `#598392` con blanco | Mezcla de `#598392` con fondo | Separadores y campos |
| Error | Fondo `#f8e7e7`, texto `#912a25` | Fondo `#442a2d`, texto `#ffd1cb` | Errores y avisos |

- **Tipografía:** pila sans-serif del sistema; texto base de 16 px, con títulos diferenciados por peso y escala.
- **Espaciado:** usar múltiplos coherentes de 4 px; separar formularios, secciones y tarjetas con espacio suficiente.
- **Controles:** reutilizar `.button`, `.button-primary`, `.button-secondary`, inputs y estados de foco existentes.
- **Iconos:** acompañar icono con texto visible o nombre accesible; no depender solo del color.
- **Tema:** claro/oscuro desde el control global; mantener contraste y estado visible en ambos temas.

## 7. Formularios, tablas y estados

- Cada campo tiene etiqueta visible; placeholder solo sirve de ejemplo.
- Los errores se muestran en lenguaje corregible y la validación del servidor es la autoridad.
- Las acciones irreversibles tienen confirmación explícita.
- Los listados deben identificar campos, búsqueda/filtros disponibles y acciones por fila.
- Las tablas en móvil no deben crear desbordamiento de toda la página; usar envoltura desplazable o tarjetas con los mismos datos y acciones.
- Cada pantalla contempla éxito, error, sin resultados y sin registros. Operaciones que tarden deben bloquear envíos repetidos o indicar que siguen procesando.

## 8. Accesibilidad y revisión WCAG

El repositorio ya contiene focos `:focus-visible`, etiquetas, texto accesible y estados `role="status"`/`role="alert"` en varias vistas. Esto es una base, no equivale a una certificación WCAG.

Lista de revisión antes de entregar:

- [ ] Recorrer cada flujo principal usando solo teclado; foco siempre visible y orden lógico.
- [ ] Revisar nombres accesibles en botones de icono, controles de tema, menú móvil y diálogos.
- [ ] Verificar contraste de texto, enlaces, campos, estados y foco en ambos temas con herramienta WCAG.
- [ ] Confirmar que formularios relacionan cada error con el campo y conservan datos válidos.
- [ ] Verificar encabezados en orden jerárquico, idioma `es`, texto alternativo pertinente y zoom al 200 %.
- [ ] Confirmar controles táctiles cómodos y ausencia de pérdida de contenido en anchuras de 360–430 px.
- [ ] Probar sensibilidad a movimiento reducido; evitar comunicar estados solo por color.

## 9. Plan de evaluación de usabilidad

La guía solicita observar al menos a tres personas ajenas al diseño, si las condiciones del curso lo permiten. Este apartado es un protocolo; no declara pruebas ya realizadas.

### Participantes y privacidad

Reclutar 3 participantes que no desarrollaron la interfaz: idealmente personal solicitante, técnico y almacén/coordinación. Registrar como P1, P2 y P3; no conservar nombres, correos ni datos sensibles.

### Tareas de prueba

1. Iniciar sesión o localizar la ayuda de acceso.
2. Encontrar cómo registrar una falla en un espacio indicado.
3. Consultar el estado de un reporte propio.
4. Como técnico, encontrar una orden y ubicar la acción para solicitar material.
5. Como almacén, localizar una requisición pendiente y encontrar el historial de movimientos.
6. Como Coordinación, localizar una incidencia y la acción de asignar o cambiar técnico.

### Hoja para registrar resultados

| Persona | Tarea | Completó sin ayuda (S/N) | Tiempo | Dudas / errores observados | Severidad (1–3) | Mejora aplicada |
| --- | --- | --- | --- | --- | --- | --- |
| P1 |  |  |  |  |  |  |
| P2 |  |  |  |  |  |  |
| P3 |  |  |  |  |  |  |

**Conclusión que debe completarse después de las sesiones:** tareas más difíciles, problemas repetidos, cambios implementados y limitaciones del muestreo. No llenar con resultados simulados.

## 10. Matriz de cumplimiento y evidencia

| Entregable de la guía | Evidencia en el proyecto | Próximo paso |
| --- | --- | --- |
| Análisis de usuarios | Sección 2 de este documento | Validar perfiles y prioridades con la institución |
| Mapa de navegación | Sección 3 y `routes/web.php` | Revisar que capturas y memoria usen rutas vigentes |
| Wireframes | Sección 5 | Contrastar con las pantallas actuales y completar capturas por rol |
| Guía de estilos | Sección 6 y `public/mantresc.css` | Verificar contraste con medición y mantener los tokens sincronizados |
| Prototipo / interfaz implementada | Vistas Laravel y capturas actuales en `docs/Interfaces/Version 2/` | Mantener capturas con datos no sensibles y enlazar prototipo navegable si el curso exige Figma |
| Pruebas de usabilidad | Protocolo y hoja vacía en sección 9 | Ejecutar con 3 personas y registrar evidencia auténtica |
| Pruebas funcionales | `tests/Feature` automatiza permisos, flujos y reglas | No sustituye pruebas con personas |

## 11. Evidencia visual

Capturas de implementación documentadas en el repositorio:

- Inicio: `docs/Interfaces/Version 2/home-light.png` y `home-dark.png`.
- Coordinación: `docs/Interfaces/Version 2/coordination-light.png`.
- Inventario: `docs/Interfaces/Version 2/inventory-dark.png`.
- Formulario móvil: `docs/Interfaces/Version 2/report-form-mobile.png`.

Antes de anexarlas a una entrega, actualizar capturas que muestren cambios posteriores y ocultar nombres/correos reales. Las imágenes prueban apariencia en el momento de captura; no prueban por sí solas usabilidad, accesibilidad ni funcionamiento de todos los enlaces.

