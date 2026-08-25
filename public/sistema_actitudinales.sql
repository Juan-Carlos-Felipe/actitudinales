-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1
-- Tiempo de generación: 20-03-2025 a las 01:14:24
-- Versión del servidor: 10.4.32-MariaDB
-- Versión de PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `sistema_actitudinales`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `alumnos`
--

CREATE TABLE `alumnos` (
  `id_alumno` int(11) NOT NULL,
  `id_usuario` int(11) DEFAULT NULL,
  `nombres` varchar(100) NOT NULL,
  `apellidos` varchar(100) NOT NULL,
  `rut` varchar(12) DEFAULT NULL,
  `id_curso` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `alumnos`
--

INSERT INTO `alumnos` (`id_alumno`, `id_usuario`, `nombres`, `apellidos`, `rut`, `id_curso`) VALUES
(44, NULL, 'Benjamín Alexander', 'Sepúlveda González', '23.984.754-4', 14),
(45, NULL, 'Luis Osvaldo', 'Fuentes Gutiérrez', '24.418.889-3', 14),
(46, NULL, 'Rafael Lorenzo', 'Rickenberg', '24.540.663-0', 14),
(47, NULL, 'Álvaro Andrés', 'Monrroy Castro', '24.588.193-2', 14),
(48, NULL, 'Yurizan Pascale', 'Navarrete Molina', '24.607.578-6', 14),
(49, NULL, 'Agustín Ignacio', 'Luengo Ortega', '24.614.375-7', 14),
(50, NULL, 'Camila Angélica', 'De La Fuente Hormazábal', '24.615.557-7', 14),
(51, NULL, 'Matilda Oriana', 'Lagos Herrera', '24.618.453-4', 14),
(52, NULL, 'Exequiel Andrés', 'Espinoza Gatica', '24.622.267-3', 14),
(53, NULL, 'Dominique Danae', 'Navarrete SepÚlveda', '24.623.275-k', 14),
(54, NULL, 'Sophia Doralis Noah', 'Fuentes Del Prado', '24.653.083-1', 14),
(55, NULL, 'Vicente Andrés', 'Jara Quezada', '24.680.670-5', 14),
(56, NULL, 'Kristel Catalina', 'Araya Becerra', '24.692.681-6', 14),
(57, NULL, 'Esteban Eleazar', 'Castro Parra', '24.693.332-4', 14),
(58, NULL, 'Eduardo Antonio', 'MuÑoz SepÚlveda', '24.703.541-9', 14),
(59, NULL, 'MatÍas Fernando', 'Carrasco Venegas', '24.703.745-4', 14),
(60, NULL, 'Sebastián Rodrigo', 'Rivas Paredes', '24.749.446-4', 14),
(61, NULL, 'Génesis Salomé', 'Muñoz Durán', '24.753.724-4', 14),
(62, NULL, 'Alonso Javier', 'Sandoval Castillo', '24.784.069-9', 14),
(63, NULL, 'Leonor Noelia', 'Sepúlveda Pilgrim', '24.784.672-7', 14),
(64, NULL, 'Genesis Juliet', 'Arias Vergara', '24.809.744-2', 14),
(65, NULL, 'Diego Alberto', 'Orellana Oviedo', '24.812.764-3', 14),
(66, NULL, 'Antonia Ester', 'Castro Venegas', '24.817.713-6', 14),
(67, NULL, 'Julieta Andrea Rosa', 'Ortega Contreras', '24.836.909-4', 14),
(68, NULL, 'Gianella Maday', 'Flores Avendaño', '24.847.439-4', 14),
(69, NULL, 'Martina Ignacia', 'GÓmez Provoste', '24.851.857-k', 14),
(70, NULL, 'Ian Antonio', 'Alarcón Oliveros', '24.864.217-3', 14),
(71, NULL, 'Laura Belén', 'Correa SepÚlveda', '24.906.888-8', 14),
(72, NULL, 'Eduardo Sebastián', 'Mendoza Ferrera', '24.912.716-7', 14),
(73, NULL, 'Faviana Emilia', 'Herrera Castillo', '24.916.668-5', 14),
(74, NULL, 'CristÓbal Alonso', 'RamÍrez SepÚlveda', '24.917.054-2', 14),
(75, NULL, 'Joaquín Ignacio', 'Blanco Maldonado', '24.939.893-4', 14);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `asignaturas`
--

CREATE TABLE `asignaturas` (
  `id_asignatura` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `id_curso` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `asignaturas`
--

INSERT INTO `asignaturas` (`id_asignatura`, `nombre`, `id_curso`) VALUES
(19, 'Artes', NULL),
(21, 'Educación Física', NULL),
(22, 'Historia', NULL),
(23, 'Alemán', NULL),
(24, 'Chino', NULL),
(25, 'Inglés', NULL),
(26, 'Lenguaje', NULL),
(27, 'Filosofía', NULL),
(29, 'Matemáticas', NULL),
(30, 'Música', NULL),
(31, 'Introducción a la Programación y Automatización', NULL),
(32, 'Instalación y configuración de equipos informáticos', NULL),
(33, 'Programación y base de datos', NULL),
(34, 'Sistemas operativos', NULL),
(35, 'Soporte a usuarios y productividad', NULL),
(36, 'Administración de Base de Datos', NULL),
(37, 'Desarrollo de Aplicaciones Web', NULL),
(38, 'Diseño de Base de Datos Relacionales', NULL),
(39, 'Emprendimiento y Empleabilidad', NULL),
(40, 'Programación Orientada a Objetos', NULL),
(41, 'Ciencias Naturales', NULL),
(42, 'Agroecología', NULL);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `configuracion_meses`
--

CREATE TABLE `configuracion_meses` (
  `mes` int(11) NOT NULL,
  `estado` tinyint(1) DEFAULT 0,
  `actualizado_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `configuracion_meses`
--

INSERT INTO `configuracion_meses` (`mes`, `estado`, `actualizado_en`) VALUES
(1, 0, '2025-03-15 21:31:51'),
(2, 0, '2025-03-15 21:31:51'),
(3, 1, '2025-03-17 11:42:11'),
(4, 1, '2025-03-17 11:42:11'),
(5, 1, '2025-03-17 11:42:11'),
(6, 1, '2025-03-17 11:42:11'),
(7, 1, '2025-03-17 11:42:11'),
(8, 1, '2025-03-17 11:42:11'),
(9, 1, '2025-03-17 11:42:11'),
(10, 1, '2025-03-17 11:42:11'),
(11, 1, '2025-03-17 11:42:11'),
(12, 1, '2025-03-17 11:42:11');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `criterios`
--

CREATE TABLE `criterios` (
  `id_criterio` int(11) NOT NULL,
  `descripcion` varchar(255) NOT NULL,
  `detalle` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `criterios`
--

INSERT INTO `criterios` (`id_criterio`, `descripcion`, `detalle`) VALUES
(1, 'Asiste regularmente a clases y cumple con puntualidad los horarios establecidos.', 'Evalúa la puntualidad y asistencia.'),
(2, 'Mantiene una actitud de buen trato y respeto hacia sus pares, contribuyendo al buen clima del aula.', 'Evalúa la convivencia y respeto hacia los compañeros.'),
(3, 'Mantiene una actitud de buen trato y respeto hacia sus profesores(as), contribuyendo al buen clima del aula.', 'Evalúa la convivencia y respeto hacia los docentes.'),
(4, 'Demuestra cuidado por su higiene y presentación personal.', 'Evalúa el cuidado personal del estudiante.'),
(5, 'Se expresa utilizando un lenguaje verbal y no verbal apropiado al contexto escolar.', 'Evalúa la comunicación adecuada en el contexto escolar.'),
(6, 'Demuestra interés por su aprendizaje participando activamente en el desarrollo de las clases.', 'Evalúa el compromiso con su aprendizaje.'),
(7, 'Utiliza adecuadamente las tecnologías, infraestructura y mobiliario del establecimiento.', 'Evalúa el uso responsable de los recursos del colegio.');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `cursos`
--

CREATE TABLE `cursos` (
  `id_curso` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `cursos`
--

INSERT INTO `cursos` (`id_curso`, `nombre`) VALUES
(14, '5° Básica A'),
(15, '6° Básica A'),
(16, '7° Básica A'),
(17, '8° Básica A'),
(18, '1° Media A'),
(19, '2° Media A'),
(20, '3° Media HC'),
(21, '3° Media TP'),
(25, '3° Media A'),
(26, '4° Media HC'),
(27, '4° Media TP'),
(28, '4° Media A');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `curso_asignatura`
--

CREATE TABLE `curso_asignatura` (
  `id` int(11) NOT NULL,
  `id_curso` int(11) DEFAULT NULL,
  `id_asignatura` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `curso_asignatura`
--

INSERT INTO `curso_asignatura` (`id`, `id_curso`, `id_asignatura`) VALUES
(221, 14, 26),
(222, 14, 29);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `descriptores`
--

CREATE TABLE `descriptores` (
  `id` int(11) NOT NULL,
  `indicator_id` int(11) NOT NULL,
  `descriptor` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `descriptores`
--

INSERT INTO `descriptores` (`id`, `indicator_id`, `descriptor`) VALUES
(3, 10, 'No ejerce ningún tipo de discriminación, respetando las diferencias individuales.'),
(4, 10, 'Evita cualquier forma de violencia física y/o psicológica hacia sus pares como burlas, sobrenombres o descalificaciones.'),
(5, 10, 'Resuelve situaciones conflictivas priorizando el diálogo.'),
(12, 12, 'Mantiene una presentación personal acorde al contexto escolar.'),
(13, 12, 'Evita adecuaciones extravagantes al uniforme escolar.'),
(14, 12, 'En el caso de varones, lleva el cabello bien peinado y arreglado. En el caso de damas, presenta un peinado adecuado y el maquillaje es discreto y acorde al rol de estudiante.'),
(15, 12, 'Evita el uso excesivo de piercings.'),
(16, 13, 'No utiliza groserías en su lenguaje cotidiano.'),
(17, 13, 'Evita expresiones corporales y/o gestuales que sean inadecuadas o irrespetuosas.'),
(18, 13, 'Emplea un código lingüístico formal apropiado al contexto escolar.'),
(19, 13, 'Utiliza expresiones de cortesía como \"por favor\", \"gracias\", \"permiso\", entre otras.'),
(20, 14, 'Participa activamente en el desarrollo de las clases demostrando esfuerzo y dedicación por las actividades propuestas.'),
(21, 14, 'Evita ausentarse sin justificación de las evaluaciones.'),
(22, 14, 'Aprovecha el tiempo de clase de manera eficiente.'),
(23, 14, 'Realiza y entrega tareas y trabajos en los plazos establecidos.'),
(24, 14, 'Lleva consigo los materiales necesarios para cada asignatura.'),
(25, 14, 'Organiza sus apuntes de clase de manera ordenada y al día, utilizando un cuaderno, una libreta digital o herramientas tecnológicas como una laptop o una tablet, dependiendo de lo requerido por la asignatura.'),
(26, 15, 'Utiliza el celular únicamente cuando cuenta con autorización del/la profesor/a.'),
(27, 15, 'Mantiene el celular guardado (en la mochila o bolsillo) cuando no se necesita para fines educativos.'),
(28, 15, 'Asegura que el celular permanezca en silencio durante la clase.'),
(29, 15, 'Solicita permiso al docente para usar el celular con fines personales y por fuerza mayor y lo hace dentro de un tiempo acotado.'),
(30, 16, 'Organiza sus materiales y útiles escolares para favorecer un espacio de trabajo ordenado.'),
(31, 16, 'Evita acumular basura, residuos u objetos innecesarios en su espacio.'),
(32, 16, 'No raya ni daña mesas, sillas, paredes u otros elementos del entorno escolar.'),
(65, 9, 'Ingresa puntualmente a todas las clases de la jornada.'),
(66, 11, 'Mantiene un trato respetuoso hacia todos los adultos y/o profesionales que intervienen en el aula.'),
(67, 11, 'Sigue las instrucciones dadas por el profesor(a).'),
(68, 11, 'Escucha con atención las explicaciones e indicaciones del profesor/a.'),
(69, 11, 'Participa activamente en la clase respetando los turnos de habla.'),
(70, 11, 'Evita conductas disruptivas como gritar o levantarse sin autorización.'),
(71, 11, 'Prioriza el diálogo para resolver conflictos.');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `estudiante_asignatura`
--

CREATE TABLE `estudiante_asignatura` (
  `id` int(11) NOT NULL,
  `id_alumno` int(11) DEFAULT NULL,
  `id_asignatura` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `estudiante_asignatura`
--

INSERT INTO `estudiante_asignatura` (`id`, `id_alumno`, `id_asignatura`) VALUES
(159, 56, 26),
(160, 70, 26),
(161, 70, 29);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `evaluaciones`
--

CREATE TABLE `evaluaciones` (
  `id_evaluacion` int(11) NOT NULL,
  `id_profesor` int(11) NOT NULL,
  `id_curso` int(11) NOT NULL,
  `mes` varchar(20) NOT NULL,
  `anio` year(4) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `evaluaciones`
--

INSERT INTO `evaluaciones` (`id_evaluacion`, `id_profesor`, `id_curso`, `mes`, `anio`) VALUES
(1, 1, 1, 'Octubre', '2024');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `evaluaciones_alumnos`
--

CREATE TABLE `evaluaciones_alumnos` (
  `id` int(11) NOT NULL,
  `id_alumno` int(11) NOT NULL,
  `id_curso` int(11) NOT NULL,
  `id_asignatura` int(11) NOT NULL,
  `mes` varchar(20) NOT NULL,
  `anio` year(4) NOT NULL,
  `fecha_evaluacion` datetime NOT NULL,
  `promedio_final` decimal(3,1) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `evaluaciones_descriptores`
--

CREATE TABLE `evaluaciones_descriptores` (
  `id` int(11) NOT NULL,
  `id_evaluacion` int(11) NOT NULL,
  `id_descriptor` int(11) NOT NULL,
  `estado` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `evaluaciones_descriptores`
--

INSERT INTO `evaluaciones_descriptores` (`id`, `id_evaluacion`, `id_descriptor`, `estado`) VALUES
(32, 2, 2, 0),
(33, 2, 12, 1),
(34, 2, 13, 1),
(35, 2, 14, 1),
(36, 2, 15, 1),
(37, 2, 26, 1),
(38, 2, 27, 1),
(39, 2, 28, 1),
(40, 2, 29, 1),
(41, 2, 3, 1),
(42, 2, 4, 1),
(43, 2, 5, 1),
(44, 2, 16, 1),
(45, 2, 17, 1),
(46, 2, 18, 1),
(47, 2, 19, 1),
(48, 2, 30, 1),
(49, 2, 31, 1),
(50, 2, 32, 1),
(51, 2, 6, 1),
(52, 2, 7, 1),
(53, 2, 8, 1),
(54, 2, 9, 1),
(55, 2, 10, 1),
(56, 2, 11, 1),
(57, 2, 20, 1),
(58, 2, 21, 1),
(59, 2, 22, 1),
(60, 2, 23, 1),
(61, 2, 24, 1),
(62, 2, 25, 1),
(63, 3, 2, 0),
(64, 3, 12, 1),
(65, 3, 13, 1),
(66, 3, 14, 1),
(67, 3, 15, 1),
(68, 3, 26, 1),
(69, 3, 27, 1),
(70, 3, 28, 1),
(71, 3, 29, 1),
(72, 3, 3, 1),
(73, 3, 4, 1),
(74, 3, 5, 1),
(75, 3, 16, 1),
(76, 3, 17, 1),
(77, 3, 18, 1),
(78, 3, 19, 1),
(79, 3, 30, 1),
(80, 3, 31, 1),
(81, 3, 32, 1),
(82, 3, 6, 1),
(83, 3, 7, 1),
(84, 3, 8, 1),
(85, 3, 9, 1),
(86, 3, 10, 1),
(87, 3, 11, 1),
(88, 3, 20, 1),
(89, 3, 21, 1),
(90, 3, 22, 1),
(91, 3, 23, 1),
(92, 3, 24, 1),
(93, 3, 25, 1),
(94, 4, 2, 0),
(95, 4, 12, 1),
(96, 4, 13, 1),
(97, 4, 14, 1),
(98, 4, 15, 1),
(99, 4, 26, 1),
(100, 4, 27, 1),
(101, 4, 28, 1),
(102, 4, 29, 1),
(103, 4, 3, 1),
(104, 4, 4, 1),
(105, 4, 5, 1),
(106, 4, 16, 1),
(107, 4, 17, 1),
(108, 4, 18, 1),
(109, 4, 19, 1),
(110, 4, 30, 1),
(111, 4, 31, 1),
(112, 4, 32, 1),
(113, 4, 6, 1),
(114, 4, 7, 1),
(115, 4, 8, 1),
(116, 4, 9, 1),
(117, 4, 10, 1),
(118, 4, 11, 1),
(119, 4, 20, 1),
(120, 4, 21, 1),
(121, 4, 22, 1),
(122, 4, 23, 1),
(123, 4, 24, 1),
(124, 4, 25, 1),
(187, 1, 2, 1),
(188, 1, 12, 1),
(189, 1, 13, 1),
(190, 1, 14, 1),
(191, 1, 15, 1),
(192, 1, 26, 1),
(193, 1, 27, 1),
(194, 1, 28, 1),
(195, 1, 29, 1),
(196, 1, 3, 0),
(197, 1, 4, 0),
(198, 1, 5, 0),
(199, 1, 16, 1),
(200, 1, 17, 1),
(201, 1, 18, 1),
(202, 1, 19, 1),
(203, 1, 30, 1),
(204, 1, 31, 1),
(205, 1, 32, 1),
(206, 1, 6, 1),
(207, 1, 7, 1),
(208, 1, 8, 1),
(209, 1, 9, 1),
(210, 1, 10, 1),
(211, 1, 11, 1),
(212, 1, 20, 1),
(213, 1, 21, 1),
(214, 1, 22, 1),
(215, 1, 23, 1),
(216, 1, 24, 1),
(217, 1, 25, 1),
(218, 5, 2, 1),
(219, 5, 12, 1),
(220, 5, 13, 1),
(221, 5, 14, 1),
(222, 5, 15, 1),
(223, 5, 26, 0),
(224, 5, 27, 0),
(225, 5, 28, 0),
(226, 5, 29, 0),
(227, 5, 3, 0),
(228, 5, 4, 1),
(229, 5, 5, 1),
(230, 5, 16, 1),
(231, 5, 17, 1),
(232, 5, 18, 1),
(233, 5, 19, 1),
(234, 5, 30, 1),
(235, 5, 31, 1),
(236, 5, 32, 1),
(237, 5, 6, 1),
(238, 5, 7, 1),
(239, 5, 8, 1),
(240, 5, 9, 1),
(241, 5, 10, 1),
(242, 5, 11, 1),
(243, 5, 20, 1),
(244, 5, 21, 1),
(245, 5, 22, 1),
(246, 5, 23, 1),
(247, 5, 24, 1),
(248, 5, 25, 1),
(311, 7, 2, 1),
(312, 7, 12, 1),
(313, 7, 13, 1),
(314, 7, 14, 1),
(315, 7, 15, 1),
(316, 7, 26, 1),
(317, 7, 27, 1),
(318, 7, 28, 1),
(319, 7, 29, 1),
(320, 7, 3, 0),
(321, 7, 4, 1),
(322, 7, 5, 0),
(323, 7, 16, 1),
(324, 7, 17, 1),
(325, 7, 18, 1),
(326, 7, 19, 1),
(327, 7, 30, 1),
(328, 7, 31, 1),
(329, 7, 32, 1),
(330, 7, 6, 1),
(331, 7, 7, 1),
(332, 7, 8, 1),
(333, 7, 9, 1),
(334, 7, 10, 1),
(335, 7, 11, 1),
(336, 7, 20, 1),
(337, 7, 21, 1),
(338, 7, 22, 1),
(339, 7, 23, 1),
(340, 7, 24, 1),
(341, 7, 25, 1),
(435, 8, 2, 0),
(436, 8, 12, 1),
(437, 8, 13, 1),
(438, 8, 14, 1),
(439, 8, 15, 1),
(440, 8, 26, 1),
(441, 8, 27, 1),
(442, 8, 28, 1),
(443, 8, 29, 1),
(444, 8, 3, 0),
(445, 8, 4, 1),
(446, 8, 5, 1),
(447, 8, 16, 1),
(448, 8, 17, 1),
(449, 8, 18, 1),
(450, 8, 19, 1),
(451, 8, 30, 1),
(452, 8, 31, 1),
(453, 8, 32, 1),
(454, 8, 6, 1),
(455, 8, 7, 1),
(456, 8, 8, 1),
(457, 8, 9, 1),
(458, 8, 10, 1),
(459, 8, 11, 1),
(460, 8, 20, 1),
(461, 8, 21, 1),
(462, 8, 22, 1),
(463, 8, 23, 1),
(464, 8, 24, 1),
(465, 8, 25, 1),
(466, 9, 2, 0),
(467, 9, 12, 0),
(468, 9, 13, 1),
(469, 9, 14, 1),
(470, 9, 15, 1),
(471, 9, 26, 0),
(472, 9, 27, 1),
(473, 9, 28, 1),
(474, 9, 29, 1),
(475, 9, 3, 1),
(476, 9, 4, 1),
(477, 9, 5, 1),
(478, 9, 16, 1),
(479, 9, 17, 1),
(480, 9, 18, 1),
(481, 9, 19, 1),
(482, 9, 30, 1),
(483, 9, 31, 1),
(484, 9, 32, 1),
(485, 9, 6, 1),
(486, 9, 7, 1),
(487, 9, 8, 1),
(488, 9, 9, 1),
(489, 9, 10, 1),
(490, 9, 11, 1),
(491, 9, 20, 1),
(492, 9, 21, 1),
(493, 9, 22, 1),
(494, 9, 23, 1),
(495, 9, 24, 1),
(496, 9, 25, 1),
(497, 10, 2, 1),
(498, 10, 12, 1),
(499, 10, 13, 1),
(500, 10, 14, 1),
(501, 10, 15, 1),
(502, 10, 26, 1),
(503, 10, 27, 1),
(504, 10, 28, 1),
(505, 10, 29, 1),
(506, 10, 3, 1),
(507, 10, 4, 1),
(508, 10, 5, 1),
(509, 10, 16, 1),
(510, 10, 17, 1),
(511, 10, 18, 1),
(512, 10, 19, 1),
(513, 10, 30, 1),
(514, 10, 31, 1),
(515, 10, 32, 1),
(516, 10, 6, 0),
(517, 10, 7, 0),
(518, 10, 8, 0),
(519, 10, 9, 0),
(520, 10, 10, 0),
(521, 10, 11, 0),
(522, 10, 20, 0),
(523, 10, 21, 0),
(524, 10, 22, 0),
(525, 10, 23, 0),
(526, 10, 24, 0),
(527, 10, 25, 0),
(528, 11, 2, 1),
(529, 11, 12, 1),
(530, 11, 13, 1),
(531, 11, 14, 1),
(532, 11, 15, 1),
(533, 11, 26, 1),
(534, 11, 27, 1),
(535, 11, 28, 1),
(536, 11, 29, 1),
(537, 11, 3, 0),
(538, 11, 4, 0),
(539, 11, 5, 0),
(540, 11, 16, 0),
(541, 11, 17, 0),
(542, 11, 18, 0),
(543, 11, 19, 0),
(544, 11, 30, 0),
(545, 11, 31, 0),
(546, 11, 32, 0),
(547, 11, 6, 1),
(548, 11, 7, 1),
(549, 11, 8, 1),
(550, 11, 9, 1),
(551, 11, 10, 1),
(552, 11, 11, 1),
(553, 11, 20, 1),
(554, 11, 21, 1),
(555, 11, 22, 1),
(556, 11, 23, 1),
(557, 11, 24, 1),
(558, 11, 25, 1),
(559, 12, 2, 0),
(560, 12, 12, 1),
(561, 12, 13, 1),
(562, 12, 14, 1),
(563, 12, 15, 1),
(564, 12, 26, 1),
(565, 12, 27, 1),
(566, 12, 28, 1),
(567, 12, 29, 1),
(568, 12, 3, 0),
(569, 12, 4, 0),
(570, 12, 5, 0),
(571, 12, 16, 1),
(572, 12, 17, 1),
(573, 12, 18, 1),
(574, 12, 19, 1),
(575, 12, 30, 1),
(576, 12, 31, 1),
(577, 12, 32, 1),
(578, 12, 6, 0),
(579, 12, 7, 0),
(580, 12, 8, 0),
(581, 12, 9, 0),
(582, 12, 10, 0),
(583, 12, 11, 0),
(584, 12, 20, 1),
(585, 12, 21, 1),
(586, 12, 22, 1),
(587, 12, 23, 1),
(588, 12, 24, 1),
(589, 12, 25, 1),
(590, 13, 2, 1),
(591, 13, 12, 1),
(592, 13, 13, 1),
(593, 13, 14, 1),
(594, 13, 15, 1),
(595, 13, 26, 1),
(596, 13, 27, 1),
(597, 13, 28, 1),
(598, 13, 29, 1),
(599, 13, 3, 1),
(600, 13, 4, 1),
(601, 13, 5, 1),
(602, 13, 16, 1),
(603, 13, 17, 1),
(604, 13, 18, 1),
(605, 13, 19, 1),
(606, 13, 30, 1),
(607, 13, 31, 1),
(608, 13, 32, 1),
(609, 13, 6, 1),
(610, 13, 7, 1),
(611, 13, 8, 1),
(612, 13, 9, 1),
(613, 13, 10, 1),
(614, 13, 11, 1),
(615, 13, 20, 1),
(616, 13, 21, 1),
(617, 13, 22, 1),
(618, 13, 23, 1),
(619, 13, 24, 1),
(620, 13, 25, 1),
(652, 6, 2, 0),
(653, 6, 12, 1),
(654, 6, 13, 1),
(655, 6, 14, 1),
(656, 6, 15, 1),
(657, 6, 26, 1),
(658, 6, 27, 1),
(659, 6, 28, 1),
(660, 6, 29, 1),
(661, 6, 3, 1),
(662, 6, 4, 1),
(663, 6, 5, 1),
(664, 6, 16, 1),
(665, 6, 17, 1),
(666, 6, 18, 1),
(667, 6, 19, 1),
(668, 6, 30, 1),
(669, 6, 31, 1),
(670, 6, 32, 1),
(671, 6, 6, 1),
(672, 6, 7, 1),
(673, 6, 8, 1),
(674, 6, 9, 1),
(675, 6, 10, 1),
(676, 6, 11, 1),
(677, 6, 20, 1),
(678, 6, 21, 1),
(679, 6, 22, 1),
(680, 6, 23, 1),
(681, 6, 24, 1),
(682, 6, 25, 1),
(714, 14, 2, 1),
(715, 14, 12, 1),
(716, 14, 13, 0),
(717, 14, 14, 1),
(718, 14, 15, 1),
(719, 14, 26, 1),
(720, 14, 27, 1),
(721, 14, 28, 1),
(722, 14, 29, 1),
(723, 14, 3, 1),
(724, 14, 4, 1),
(725, 14, 5, 1),
(726, 14, 16, 1),
(727, 14, 17, 1),
(728, 14, 18, 1),
(729, 14, 19, 1),
(730, 14, 30, 1),
(731, 14, 31, 1),
(732, 14, 32, 1),
(733, 14, 6, 1),
(734, 14, 7, 0),
(735, 14, 8, 0),
(736, 14, 9, 1),
(737, 14, 10, 1),
(738, 14, 11, 1),
(739, 14, 20, 1),
(740, 14, 21, 1),
(741, 14, 22, 1),
(742, 14, 23, 1),
(743, 14, 24, 1),
(744, 14, 25, 1),
(745, 15, 65, 0),
(746, 15, 12, 1),
(747, 15, 13, 1),
(748, 15, 14, 1),
(749, 15, 15, 1),
(750, 15, 26, 1),
(751, 15, 27, 1),
(752, 15, 28, 1),
(753, 15, 29, 1),
(754, 15, 3, 1),
(755, 15, 4, 1),
(756, 15, 5, 1),
(757, 15, 16, 1),
(758, 15, 17, 1),
(759, 15, 18, 1),
(760, 15, 19, 1),
(761, 15, 30, 1),
(762, 15, 31, 1),
(763, 15, 32, 1),
(764, 15, 66, 1),
(765, 15, 67, 1),
(766, 15, 68, 1),
(767, 15, 69, 1),
(768, 15, 70, 1),
(769, 15, 71, 1),
(770, 15, 20, 1),
(771, 15, 21, 1),
(772, 15, 22, 1),
(773, 15, 23, 1),
(774, 15, 24, 1),
(775, 15, 25, 1);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `indicadores`
--

CREATE TABLE `indicadores` (
  `id` int(11) NOT NULL,
  `descripcion` varchar(255) NOT NULL,
  `norma` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `indicadores`
--

INSERT INTO `indicadores` (`id`, `descripcion`, `norma`) VALUES
(9, 'Ingresa puntualmente a clases.', 'Cumple con puntualidad los horarios establecidos.'),
(10, 'Trata con respeto a sus compañeros/as.', 'Muestra respeto hacia sus pares en todo momento.'),
(11, 'Trata con respeto a sus profesores/as.', 'Manifiesta un trato respetuoso hacia los docentes y otros adultos presentes en el aula.'),
(12, 'Demuestra cuidado por su presentación personal.', 'Mantiene una presentación personal acorde al contexto escolar.'),
(13, 'Se expresa utilizando un lenguaje verbal y no verbal apropiado al contexto escolar.', 'Utiliza un lenguaje respetuoso y adecuado en todas sus interacciones.'),
(14, 'Demuestra interés en su aprendizaje.', 'Se compromete activamente con su proceso educativo.'),
(15, 'Utiliza el celular con fines pedagógicos. ', 'Cumple con las normas sobre el uso del celular en el aula.'),
(16, 'Mantiene su lugar de trabajo limpio y ordenado.', 'Mantiene un ambiente de trabajo limpio y organizado.');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `notas`
--

CREATE TABLE `notas` (
  `id_nota` int(11) NOT NULL,
  `id_evaluacion` int(11) NOT NULL,
  `id_alumno` int(11) NOT NULL,
  `id_criterio` int(11) NOT NULL,
  `evaluacion` enum('S','G','R/V') NOT NULL,
  `id_indicador` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `perfiles`
--

CREATE TABLE `perfiles` (
  `id_perfil` int(11) NOT NULL,
  `id_usuario` int(11) NOT NULL,
  `nombre_completo` varchar(100) DEFAULT NULL,
  `telefono` varchar(20) DEFAULT NULL,
  `descripcion` text DEFAULT NULL,
  `imagen` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `profesores`
--

CREATE TABLE `profesores` (
  `id_profesor` int(11) NOT NULL,
  `id_usuario` int(11) DEFAULT NULL,
  `nombres` varchar(100) NOT NULL,
  `apellidos` varchar(100) NOT NULL,
  `genero` enum('Masculino','Femenino') NOT NULL,
  `imagen_perfil` varchar(255) DEFAULT 'user_1.png',
  `rut` varchar(12) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `profesores`
--

INSERT INTO `profesores` (`id_profesor`, `id_usuario`, `nombres`, `apellidos`, `genero`, `imagen_perfil`, `rut`) VALUES
(1, NULL, 'Juan Carlos', 'Figueroa Coloma', 'Masculino', 'user_1.png', NULL),
(4, 5, 'Jessica', 'Figueroa Coloma', 'Masculino', 'user_2.png', NULL),
(15, 16, 'Luciano Andrés', 'Alarcón Oliveros', 'Masculino', 'user_1.png', '21.542.729-3'),
(17, 18, 'Camilo', 'Alarcón Oliveros', 'Masculino', 'user_1.png', '24.864.217-3'),
(22, 23, 'Juan', 'Pérez', 'Masculino', 'user_1.png', '12.345.678-9');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `profesor_curso_asignatura`
--

CREATE TABLE `profesor_curso_asignatura` (
  `id` int(11) NOT NULL,
  `id_profesor` int(11) NOT NULL,
  `id_curso` int(11) NOT NULL,
  `id_asignatura` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `profesor_curso_asignatura`
--

INSERT INTO `profesor_curso_asignatura` (`id`, `id_profesor`, `id_curso`, `id_asignatura`) VALUES
(155, 4, 14, 29);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `roles`
--

CREATE TABLE `roles` (
  `id_rol` int(11) NOT NULL,
  `nombre` varchar(50) NOT NULL,
  `descripcion` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `roles`
--

INSERT INTO `roles` (`id_rol`, `nombre`, `descripcion`) VALUES
(1, 'Super Admin', 'Acceso completo al sistema.'),
(2, 'Admin', 'Gestión de cursos y asignaciones.'),
(3, 'Profesor', 'Evaluación y gestión de notas de estudiantes.'),
(4, 'Alumno', 'Solo visualización de notas actitudinales.');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `usuarios`
--

CREATE TABLE `usuarios` (
  `id_usuario` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `id_rol` int(11) NOT NULL,
  `id_profesor` int(11) DEFAULT NULL,
  `id_alumno` int(11) DEFAULT NULL,
  `imagen_perfil` varchar(255) DEFAULT 'user_1.png',
  `cambio_password` tinyint(1) DEFAULT 1,
  `reset_token` varchar(64) DEFAULT NULL,
  `reset_token_expiry` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `usuarios`
--

INSERT INTO `usuarios` (`id_usuario`, `username`, `password`, `email`, `id_rol`, `id_profesor`, `id_alumno`, `imagen_perfil`, `cambio_password`, `reset_token`, `reset_token_expiry`) VALUES
(2, 'juancarlosfelipe', '$2y$10$0tvg7X2jVvxZXJhdpnMGneJ4LoVcbo71dwA0Ogj0eOgB92txUkkly', 'jcfigueroa.coloma@gmail.com', 1, NULL, NULL, 'user_1.png', 1, NULL, NULL),
(5, 'jessica.figueroacoloma', '$2y$10$9aGRu0sCAUwg.Gz0cZvyXucZ7raF4fjnr7HY/Wbw2bwadCeVkLn8m', 'jessica.figueroa@liceotecnicopuentenuble.cl', 3, 4, NULL, '67d80abb50055_profile.jpg', 0, NULL, NULL),
(16, 'oscar.munoz@liceotenicopuentenuble.cl', '$2y$10$6iuVS7ZnCmVQ.2HzlXvtMuUUUH.ND8al2MRRBFOz1UOMp2Sm53pV6', 'oscar.munoz@liceotenicopuentenuble.cl', 3, NULL, NULL, 'user_1.png', 1, NULL, NULL),
(18, 'jessicafi@hotmail.cl', '$2y$10$F6Ewao71DNf1W6LazXmJY.UIelxObVJJijIVcbk//BibdMlBLlhMG', 'jessicafi@hotmail.cl', 3, NULL, NULL, 'user_1.png', 1, NULL, NULL),
(23, 'juan.prez', '$2y$10$of603teShUK3HN8Qfm19R.7IfzwXYaRUYWOujEvcKUGp0midf37AC', 'juan.perez@escuela.cl', 3, NULL, NULL, 'user_1.png', 1, NULL, NULL);

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `alumnos`
--
ALTER TABLE `alumnos`
  ADD PRIMARY KEY (`id_alumno`),
  ADD UNIQUE KEY `id_usuario` (`id_usuario`),
  ADD UNIQUE KEY `rut` (`rut`),
  ADD KEY `id_curso` (`id_curso`);

--
-- Indices de la tabla `asignaturas`
--
ALTER TABLE `asignaturas`
  ADD PRIMARY KEY (`id_asignatura`),
  ADD KEY `id_curso` (`id_curso`);

--
-- Indices de la tabla `configuracion_meses`
--
ALTER TABLE `configuracion_meses`
  ADD PRIMARY KEY (`mes`);

--
-- Indices de la tabla `criterios`
--
ALTER TABLE `criterios`
  ADD PRIMARY KEY (`id_criterio`);

--
-- Indices de la tabla `cursos`
--
ALTER TABLE `cursos`
  ADD PRIMARY KEY (`id_curso`);

--
-- Indices de la tabla `curso_asignatura`
--
ALTER TABLE `curso_asignatura`
  ADD PRIMARY KEY (`id`),
  ADD KEY `id_curso` (`id_curso`),
  ADD KEY `id_asignatura` (`id_asignatura`);

--
-- Indices de la tabla `descriptores`
--
ALTER TABLE `descriptores`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_indicador` (`indicator_id`);

--
-- Indices de la tabla `estudiante_asignatura`
--
ALTER TABLE `estudiante_asignatura`
  ADD PRIMARY KEY (`id`),
  ADD KEY `id_alumno` (`id_alumno`),
  ADD KEY `id_asignatura` (`id_asignatura`);

--
-- Indices de la tabla `evaluaciones`
--
ALTER TABLE `evaluaciones`
  ADD PRIMARY KEY (`id_evaluacion`),
  ADD KEY `id_profesor` (`id_profesor`),
  ADD KEY `id_curso` (`id_curso`);

--
-- Indices de la tabla `evaluaciones_alumnos`
--
ALTER TABLE `evaluaciones_alumnos`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `evaluaciones_descriptores`
--
ALTER TABLE `evaluaciones_descriptores`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `indicadores`
--
ALTER TABLE `indicadores`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `notas`
--
ALTER TABLE `notas`
  ADD PRIMARY KEY (`id_nota`),
  ADD KEY `id_evaluacion` (`id_evaluacion`),
  ADD KEY `id_alumno` (`id_alumno`),
  ADD KEY `id_criterio` (`id_criterio`),
  ADD KEY `id_indicador` (`id_indicador`);

--
-- Indices de la tabla `perfiles`
--
ALTER TABLE `perfiles`
  ADD PRIMARY KEY (`id_perfil`),
  ADD KEY `id_usuario` (`id_usuario`);

--
-- Indices de la tabla `profesores`
--
ALTER TABLE `profesores`
  ADD PRIMARY KEY (`id_profesor`),
  ADD UNIQUE KEY `id_usuario` (`id_usuario`),
  ADD UNIQUE KEY `rut` (`rut`);

--
-- Indices de la tabla `profesor_curso_asignatura`
--
ALTER TABLE `profesor_curso_asignatura`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_asignacion` (`id_profesor`,`id_curso`,`id_asignatura`),
  ADD KEY `id_curso` (`id_curso`),
  ADD KEY `id_asignatura` (`id_asignatura`);

--
-- Indices de la tabla `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id_rol`);

--
-- Indices de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`id_usuario`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `alumnos`
--
ALTER TABLE `alumnos`
  MODIFY `id_alumno` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=77;

--
-- AUTO_INCREMENT de la tabla `asignaturas`
--
ALTER TABLE `asignaturas`
  MODIFY `id_asignatura` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=44;

--
-- AUTO_INCREMENT de la tabla `criterios`
--
ALTER TABLE `criterios`
  MODIFY `id_criterio` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT de la tabla `cursos`
--
ALTER TABLE `cursos`
  MODIFY `id_curso` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=31;

--
-- AUTO_INCREMENT de la tabla `curso_asignatura`
--
ALTER TABLE `curso_asignatura`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=223;

--
-- AUTO_INCREMENT de la tabla `descriptores`
--
ALTER TABLE `descriptores`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=72;

--
-- AUTO_INCREMENT de la tabla `estudiante_asignatura`
--
ALTER TABLE `estudiante_asignatura`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=162;

--
-- AUTO_INCREMENT de la tabla `evaluaciones`
--
ALTER TABLE `evaluaciones`
  MODIFY `id_evaluacion` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de la tabla `evaluaciones_alumnos`
--
ALTER TABLE `evaluaciones_alumnos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT de la tabla `evaluaciones_descriptores`
--
ALTER TABLE `evaluaciones_descriptores`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=776;

--
-- AUTO_INCREMENT de la tabla `indicadores`
--
ALTER TABLE `indicadores`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=32;

--
-- AUTO_INCREMENT de la tabla `notas`
--
ALTER TABLE `notas`
  MODIFY `id_nota` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `perfiles`
--
ALTER TABLE `perfiles`
  MODIFY `id_perfil` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `profesores`
--
ALTER TABLE `profesores`
  MODIFY `id_profesor` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT de la tabla `profesor_curso_asignatura`
--
ALTER TABLE `profesor_curso_asignatura`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=156;

--
-- AUTO_INCREMENT de la tabla `roles`
--
ALTER TABLE `roles`
  MODIFY `id_rol` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  MODIFY `id_usuario` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `asignaturas`
--
ALTER TABLE `asignaturas`
  ADD CONSTRAINT `asignaturas_ibfk_1` FOREIGN KEY (`id_curso`) REFERENCES `cursos` (`id_curso`) ON DELETE CASCADE;

--
-- Filtros para la tabla `curso_asignatura`
--
ALTER TABLE `curso_asignatura`
  ADD CONSTRAINT `curso_asignatura_ibfk_1` FOREIGN KEY (`id_curso`) REFERENCES `cursos` (`id_curso`),
  ADD CONSTRAINT `curso_asignatura_ibfk_2` FOREIGN KEY (`id_asignatura`) REFERENCES `asignaturas` (`id_asignatura`);

--
-- Filtros para la tabla `descriptores`
--
ALTER TABLE `descriptores`
  ADD CONSTRAINT `descriptores_ibfk_1` FOREIGN KEY (`indicator_id`) REFERENCES `indicadores` (`id`),
  ADD CONSTRAINT `fk_indicador` FOREIGN KEY (`indicator_id`) REFERENCES `indicadores` (`id`);

--
-- Filtros para la tabla `estudiante_asignatura`
--
ALTER TABLE `estudiante_asignatura`
  ADD CONSTRAINT `estudiante_asignatura_ibfk_1` FOREIGN KEY (`id_alumno`) REFERENCES `alumnos` (`id_alumno`),
  ADD CONSTRAINT `estudiante_asignatura_ibfk_2` FOREIGN KEY (`id_asignatura`) REFERENCES `asignaturas` (`id_asignatura`);

--
-- Filtros para la tabla `perfiles`
--
ALTER TABLE `perfiles`
  ADD CONSTRAINT `perfiles_ibfk_1` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`);

--
-- Filtros para la tabla `profesor_curso_asignatura`
--
ALTER TABLE `profesor_curso_asignatura`
  ADD CONSTRAINT `profesor_curso_asignatura_ibfk_1` FOREIGN KEY (`id_profesor`) REFERENCES `profesores` (`id_profesor`),
  ADD CONSTRAINT `profesor_curso_asignatura_ibfk_2` FOREIGN KEY (`id_curso`) REFERENCES `cursos` (`id_curso`),
  ADD CONSTRAINT `profesor_curso_asignatura_ibfk_3` FOREIGN KEY (`id_asignatura`) REFERENCES `asignaturas` (`id_asignatura`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
