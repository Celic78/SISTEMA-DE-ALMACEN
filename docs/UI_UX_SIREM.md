# Diseño UI/UX de SIRE-M

[Guía visual y resultados de las etapas 1 y 2](ui-ux/guia.html) · Revisión local de diciembre de 2026.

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
| Reportes del personal | `/reportes/crear`, `/reportes/mis-reportes`, `/reportes/estado`, `POST /reportes` |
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
2. Elige el edificio o área externa. Cuando haya varias opciones, selecciona la planta y el tipo de espacio. En Docencia 1 las aulas 1 a 10 corresponden a planta baja y las aulas 11 a 27 a planta alta.
3. Selecciona el espacio y el bien afectado. Si el mueble no aparece, usa la opción de captura manual. El número de identificación es opcional. Los conteos del inventario se consultan por separado.
4. Describe la falla en 10 a 2 000 caracteres. La fecha se obtiene automáticamente. Adjunta una fotografía obligatoria en JPG, PNG o WebP de hasta 10 MB.
5. Envía el reporte y consulta el folio en **Mis reportes**. El límite es de tres reportes por día.

### 4.3 Asignación y atención

1. Coordinación encuentra una incidencia y selecciona técnico.
2. La orden aparece en la vista de asignaciones/en proceso y en las órdenes del técnico asignado.
3. El técnico revisa datos, registra avances y solicita material cuando lo necesita.
4. Almacén despacha el material y se descuenta la existencia. Confirmar la recolección conserva ese saldo. Si se registra que el material despachado no fue recogido, se reintegra al inventario.
5. El técnico registra el cierre y su evidencia; Coordinación y solicitante consultan el resultado según permisos.

### 4.4 Búsqueda y exportación

1. La persona abre historial, incidencias, inventario o movimientos.
2. Aplica búsqueda/filtros disponibles y revisa el alcance del resultado.
3. Usa la acción de exportación de esa pantalla cuando esté disponible; el archivo conserva los filtros admitidos por el módulo.

## 5. Wireframes funcionales

[Abrir el prototipo local](ui-ux/prototipo.html) · [Consultar los 19 wireframes](ui-ux/wireframes.pdf)

### Etapa 4. Recorridos de evaluación

El prototipo reconstruye pantallas de la implementación para evaluar su navegación. El botón **Capturas reales** permite contrastarlas con seis imágenes del entorno de prueba. La barra superior pertenece al simulador. El selector abre casos independientes y reemplaza el recorrido en curso. Para seguir el mismo folio se utilizan las acciones dentro de la pantalla. **Wireframe** alterna la presentación sin perder el avance.

1. **Acceso y reporte.** Pulsar Entrar y Nuevo reporte. Elegir Docencia 1, planta alta, aula 11 y Silla. Avanzar, usar el ejemplo de descripción, adjuntar la imagen de muestra y enviar. Localizar OT-2026-1 en Mis reportes.
2. **Consulta y asignación.** Revisar en Coordinación. Buscar el folio, abrir el detalle, asignar y abrir como técnico. Solicitar una pieza al aceptar. En Almacén, despachar, confirmar, revisar Inventario e Historial de movimientos y volver a Requisiciones. Confirmar la recogida. El saldo pasa de 23 a 22 una sola vez.
3. **Cierre.** Continuar como técnico, documentar la solución, adjuntar evidencia de muestra y confirmar. Verificar el estado en Trabajos terminados y como solicitante. Repetir con Aceptar sin material. La existencia debe permanecer en 23.
4. **Edición.** Entrar como Coordinación, abrir Edificios y espacios y editar la ficha. Probar un nombre vacío, cancelar y volver a guardar con un nombre válido. Esta ficha es independiente del catálogo del caso.

Los esquemas 01 y 18 cubren acceso y recuperación. El 02 muestra el panel. Los esquemas 03 a 06 cubren la captura y consulta, 07 a 14 la atención, 15 a 17 el perfil y los espacios, y 19 la falta de permisos. Se simulan envío, errores, confirmaciones y listas vacías. Los esquemas siguientes resumen la estructura de referencia del sistema.

El ejemplo se limita a un folio, un edificio y una pieza de prueba. Cambiar de perfil dentro de la demostración representa la entrega del trabajo entre participantes. Los adjuntos son ilustrativos. El prototipo no autentica, no procesa fotografías y no modifica Laravel. Las capturas de la bisagra corresponden a otra prueba. Los resultados con participantes quedan para la etapa 5.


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
[Edificio o área externa] [Planta si aplica]
[Tipo de espacio si aplica] [Espacio]
[Bien afectado o captura manual] [Número opcional]
[Siguiente]

Paso 2: fecha automática y descripción
Paso 3: fotografía obligatoria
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

La guía de estilos proporcionada por el equipo (guia-estilos.tex) se contrastó con public/mantresc.css y public/mantresc-acceso.css. El menú lateral privado conserva el fondo #01161E en ambos temas. La superficie blanca corresponde a tarjetas del tema claro.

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

El texto base usa Segoe UI, system-ui y sans-serif a 16 px. En el portal público la altura de línea es 1.55. Los espacios de 8, 12, 16 y 24 px separan elementos relacionados, controles y secciones. La sombra de referencia es 0 3px 12px con un 10 % de opacidad. Las miniaturas usan un radio de 0.6 rem y los diálogos de referencia, 0.8 rem.

La acción principal usa texto blanco sobre petróleo en claro y tinta sobre salvia en oscuro. La secundaria deja visible el contorno. El foco usa un trazo de 3 px separado 4 px, con un tono claro sobre el menú oscuro. El botón de cierre móvil tiene una altura mínima de 44 px. Cada icono interactivo debe tener un nombre accesible. Se respeta la preferencia de movimiento reducido.

El selector cambia data-theme mediante mantresc-theme.js. El menú público se compacta hasta 760 px y el privado hasta 900 px. En móvil se conserva el acceso al perfil y al tema al cerrar el menú.

## 7. Formularios, tablas y estados

- Cada campo tiene etiqueta visible; placeholder solo sirve de ejemplo.
- Los errores se muestran en lenguaje corregible y la validación del servidor es la autoridad.
- Las acciones irreversibles tienen confirmación explícita.
- Los listados deben identificar campos, búsqueda/filtros disponibles y acciones por fila.
- Las tablas en móvil no deben crear desbordamiento de toda la página; usar envoltura desplazable o tarjetas con los mismos datos y acciones.
- Cada pantalla contempla éxito, error, sin resultados y sin registros. Operaciones que tarden deben bloquear envíos repetidos o indicar que siguen procesando.

## 8. Resultados de las etapas 1 y 2

Las dos matrices se obtuvieron en Edge con Playwright y una base SQLite aislada. Cada caso combina perfil y ruta solicitada. Varias rutas conducen a la misma pantalla.

- **Etapa 1 · Adaptación.** 47 casos en 34 rutas finales. Las 376 mediciones coincidieron con el ancho esperado a 360, 375, 430, 768, 820, 1024, 1280 y 1366 px. Todas las respuestas finales fueron HTTP 200. El ancho global no permite descartar recortes dentro de un control.
- **Etapa 2 · Accesibilidad.** Se revisaron 47 casos en claro a 1366 px y los mismos 47 en oscuro a 375 px. Se detectaron dos incidencias iniciales. Tras corregirlas, axe-core 4.10.3 no señaló incidencias en las 94 revisiones.
- **Límites.** Se aplicaron las etiquetas wcag2a, wcag2aa, wcag21aa y wcag22aa. Los resultados corresponden a esas reglas y combinaciones. La revisión complementaria invierte los temas. La revisión no certifica conformidad WCAG.

### Adaptación de las vistas

En móvil, el selector «Pertenece a (opcional)» ensanchaba la cuadrícula. En las pruebas a 360, 375 y 430 px la página llegaba a 689 px de ancho.

- **Resultado.** Tras ajustar la cuadrícula, la página conserva el ancho de la ventana. En Perfiles también se corrigió un ancho de 378 px en las vistas de 360 y 375 px.
- **Disponibilidad.** Actividad e Historial devolvían el error 500. Tras corregir sus plantillas, ambas vistas respondieron con HTTP 200 en la revisión final.

### Interacción y accesibilidad

La revisión combinó el análisis automático con recorridos por teclado y comprobaciones del formulario.

- **Menú y teclado.** En el portal, abrir el menú lleva el foco a Inicio. Escape lo devuelve al control de apertura. El menú privado oculto queda fuera del recorrido por teclado.
- **Nuevo reporte.** Al avanzar, el foco llega al encabezado del paso. Al volver se conserva el texto. Los errores aparecen junto al campo. Durante un envío simulado se bloqueó el segundo intento.
- **Contraste.** Se corrigió el contraste del enlace Módulos en la portada clara.
- **Paginación.** En Actividad se corrigió el uso de aria-label en un elemento inactivo.
- **Alcance.** La revisión complementaria de esta sección detalla las pruebas posteriores y sus límites.

[Mediciones de ancho por ruta](ui-ux/evidencias/Etapa-1-SIRE-M.csv) · [Resultados de axe antes y después](ui-ux/evidencias/Etapa-2-SIRE-M.csv)

### Revisión complementaria de accesibilidad

[Consultar las 188 comprobaciones de presentación](ui-ux/evidencias/Etapa-2-complemento.csv). En la copia de ensayo se invirtieron los temas de la primera revisión. Axe no señaló incidencias en 47 casos a 375 px en claro y 47 a 1366 px en oscuro. Se comprobó además el ancho de página a 320 y 683 px. Los cuatro tamaños dieron respuestas finales HTTP 200 sin desbordamiento global. En 683 por 384 píxeles se simuló el espacio disponible de una ventana de 1366 por 768 al 200 %. Queda por verificar el aumento nativo del navegador.

En Edge se reprodujeron pulsaciones de teclado y se inspeccionó el árbol de accesibilidad. Se comprobó el salto al contenido y el retorno del foco con Escape en ambos menús, los avisos de privacidad y cookies, la decisión de mantener la sesión, la cámara simulada y el visor de imágenes. El selector conserva el nombre Tema oscuro y comunica su estado mediante aria-pressed. La preferencia de movimiento reducido se aplica también a las transiciones de los controles.

En Nuevo reporte se deshabilitó Siguiente durante la consulta del inventario. En una segunda prueba con retardo se verificó la espera, el foco en los títulos de los pasos y la conservación de la descripción al volver. Axe tampoco detectó alertas en el paso de descripción a 683 px en ambos temas. Se eliminó la alerta redundante del campo cuando el resumen ya comunica errores del servidor.

Continúan pendientes el uso de un lector de pantalla con salida de voz y la comprobación táctil en equipo físico. La inspección del árbol accesible permite revisar nombres y estados, pero no comprobar la lectura efectiva.

## 9. Etapa 5. Evaluación de usabilidad

[Cuestionarios y registro editable](ui-ux/usabilidad.html) · [Cuadernillo para imprimir](ui-ux/usabilidad.pdf)

Instrumentos preparados según las secciones 17, 19 y 20 de la guía del profesor. Las sesiones, el análisis de hallazgos y la comprobación de las mejoras quedan pendientes.

Cada participante externo al diseño (P1, P2 y P3) realiza las mismas siete tareas en móvil. Se observa el acceso, el registro de una silla dañada en el aula 11, la consulta del folio, la asignación, la solicitud de material, el movimiento de almacén y el cierre. La prueba evalúa la navegación simulada del prototipo de la etapa 4. Las restricciones de la simulación se registran por separado.

La página 2 contiene las consignas para participantes. Las páginas 1 y 3 corresponden a moderación. Las páginas 4 a 9 reúnen los cuestionarios iniciales y finales y las tablas individuales. Las dos últimas permiten priorizar problemas, documentar cambios y comparar el segundo intento con el primero.

Anotar segundos, errores, ayudas, facilidad y gravedad por tarea. El porcentaje de autonomía considera únicamente intentos registrados. Informar también los recuentos y las interrupciones. Con tres participantes los hallazgos son exploratorios.

Tras cada sesión, guardar una copia HTML y abrir esa copia para continuar. Mantener los registros individuales fuera del repositorio. El informe debe distinguir lo observado, lo propuesto y lo que se verificó después de los cambios.

## 10. Seguimiento de la guía del profesor

Referencia de evaluación, secciones 16 a 20 de la Guía completa UI/UX Laravel, Proyecto Integrador. La ponderación indica el valor del rubro, sin asignar calificaciones al equipo.

| Criterio | Evidencia disponible | Por completar |
| --- | --- | --- |
| Usuarios y tareas (15 %) | Secciones 1 y 2 | Validar prioridades con los perfiles |
| Navegación y jerarquía (15 %) | Mapa, cuatro flujos y guía visual, secciones 3, 4 y 6 | Contrastar el orden de acciones con participantes |
| Wireframes y prototipo (15 %) | 19 wireframes y prototipo HTML navegable, sección 5 | Evaluar los recorridos con participantes |
| Formularios (10 %) | Acceso, panel y captura por pasos, secciones 4 y 5 | Documentar recuperación de errores en cada formulario |
| Adaptación (15 %) | Matriz de ocho anchos y capturas, secciones 8 y 11 | Comprobar tablas y detalles en equipos físicos |
| Accesibilidad (10 %) | Axe, foco y menú, sección 8 | Verificar zoom nativo, lector de pantalla y equipo físico |
| Respuesta de la interfaz (10 %) | Envío, validación, confirmación y estados vacíos, secciones 4, 7 y 8 | Capturar éxito, carga, error y vacío por flujo |
| Pruebas (10 %) | Matrices técnicas y protocolo, secciones 8 y 9 | Observar participantes y repetir después de corregir |

## 11. Evidencia visual

| Edificios y espacios antes del ajuste | Después del ajuste |
| --- | --- |
| ![Selector que excedía la vista móvil](ui-ux/evidencias/ux375.png) | ![Formulario ajustado al ancho móvil](ui-ux/evidencias/edif-final.png) |

Las imágenes tienen recortes distintos. Para comparar anchos se debe consultar la matriz de la primera etapa.

- [Menú privado en móvil](ui-ux/evidencias/etapa2-menu.png)
- [Selección del aula 11 en Docencia 1](ui-ux/evidencias/inv49-aula11.png)
- [Selección de Cafetería](ui-ux/evidencias/inv49-cafe.png)

Las capturas previas en Interfaces/Version 2 se conservan como antecedentes. Para la entrega se seleccionaron ejemplos de la revisión local sin credenciales ni datos de contacto.
