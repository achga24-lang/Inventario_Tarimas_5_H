-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1
-- Tiempo de generación: 08-12-2026 a las 12:10:01
-- Versión del servidor: 10.11.19-MariaDB
-- Versión de PHP: 8.3.37

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `inventario_tarimas`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `altas`
--

CREATE TABLE `altas` (
  `id_alta` int(11) NOT NULL,
  `id_tarima` int(11) NOT NULL,
  `id_usuario` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  `observaciones` varchar(255) DEFAULT NULL
) ;

--
-- Volcado de datos para la tabla `altas`
--

INSERT INTO `altas` (`id_alta`, `id_tarima`, `id_usuario`, `cantidad`, `fecha`, `observaciones`) VALUES
(1, 1, 1, 10, '2026-11-01 09:00:00', 'Entrada inicial de prueba'),
(2, 2, 1, 8, '2026-11-02 09:30:00', 'Reposicion'),
(3, 3, 2, 12, '2026-11-03 10:00:00', 'Entrada de almacen'),
(4, 4, 1, 6, '2026-11-04 11:00:00', 'Entrada de prueba'),
(5, 1, 3, 5, '2026-11-05 12:00:00', 'Ajuste de inventario'),
(6, 6, 1, 20, '2026-12-08 00:34:54', 'Prueba de funcionamiento del modulo de altas'),
(7, 7, 6, 20, '2026-12-08 03:57:52', 'Prueba de entrada de tarimas');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `tarimas`
--

CREATE TABLE `tarimas` (
  `id_tarima` int(11) NOT NULL,
  `codigo` varchar(20) NOT NULL,
  `tipo` varchar(30) NOT NULL,
  `descripcion` varchar(150) DEFAULT NULL,
  `precio` decimal(10,2) NOT NULL,
  `inventario_inicial` int(11) NOT NULL DEFAULT 0,
  `estado_disponibilidad` enum('Disponible','No disponible') NOT NULL DEFAULT 'Disponible',
  `activo` tinyint(1) NOT NULL DEFAULT 1
) ;

--
-- Volcado de datos para la tabla `tarimas`
--

INSERT INTO `tarimas` (`id_tarima`, `codigo`, `tipo`, `descripcion`, `precio`, `inventario_inicial`, `estado_disponibilidad`, `activo`) VALUES
(1, 'TAR-030', '30', 'Tarima de 30', 150.00, 100, 'Disponible', 1),
(2, 'TAR-036', '36', 'Tarima de 36', 170.00, 100, 'Disponible', 1),
(3, 'TAR-042', '42', 'Tarima de 42', 230.00, 100, 'Disponible', 1),
(4, 'TAR-048', '48', 'Tarima de 48', 270.00, 100, 'Disponible', 1),
(5, 'TAR-060', '60', 'Tarima de prueba actualizada', 280.00, 120, 'Disponible', 0),
(6, 'TAR-061', '61', 'Tarima para pruebas de altas y ventas', 250.00, 0, 'No disponible', 1),
(7, 'TAR-062', '62', 'Tarima de prueba actualizada', 280.00, 15, 'Disponible', 0);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `usuarios`
--

CREATE TABLE `usuarios` (
  `id_usuario` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `usuario` varchar(50) NOT NULL,
  `correo` varchar(120) DEFAULT NULL,
  `contrasena` varchar(255) NOT NULL,
  `rol` enum('Administrador','Empleado','Coadministrador') NOT NULL DEFAULT 'Empleado',
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `usuarios`
--

INSERT INTO `usuarios` (`id_usuario`, `nombre`, `usuario`, `correo`, `contrasena`, `rol`, `activo`, `fecha_registro`) VALUES
(1, 'Administrador del sistema', 'admin', 'admin@inventario.local', '$2y$12$SsPywI2DxG/kKDgYJRKNd.pxAGeG.eVD5mIPsutH0KOoXrwSJ.lKe', 'Administrador', 1, '2026-11-25 02:16:58'),
(2, 'Ana Lopez', 'alopez', 'ana@inventario.local', 'cambiar_esta_clave', 'Empleado', 1, '2026-11-25 02:16:58'),
(3, 'Carlos Ruiz', 'cruiz', 'carlos@inventario.local', 'cambiar_esta_clave', 'Empleado', 1, '2026-11-25 02:16:58'),
(4, 'Maria Perez', 'mperez', 'maria@inventario.local', 'cambiar_esta_clave', 'Empleado', 1, '2026-11-25 02:16:58'),
(5, 'Luis Garcia', 'lgarcia', 'luis@inventario.local', 'cambiar_esta_clave', 'Empleado', 1, '2026-11-25 02:16:58'),
(6, 'Karen Barrera Lopez', 'Karen', NULL, '$2y$10$iwCj.K3pevR8umcTCwIWgeaeLfoFCjnx3sxJZapojJWf0cEKWUDIS', 'Coadministrador', 1, '2026-12-08 03:44:01'),
(7, 'Anahi Chavez Garcia', 'Ann', NULL, '$2y$10$G0HzWsS5XS2nyl.aLHMqy.NHZlCtTQn9WqLsbDCbQJY/lIlsL6Jm6', 'Coadministrador', 1, '2026-12-08 04:06:05');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `ventas`
--

CREATE TABLE `ventas` (
  `id_venta` int(11) NOT NULL,
  `id_tarima` int(11) NOT NULL,
  `id_usuario` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `precio_unitario` decimal(10,2) NOT NULL,
  `cliente_texto` varchar(120) NOT NULL DEFAULT 'Público General',
  `telefono` varchar(10) DEFAULT NULL,
  `direccion_entrega` varchar(255) DEFAULT NULL,
  `referencias` varchar(255) DEFAULT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp()
) ;

--
-- Volcado de datos para la tabla `ventas`
--

INSERT INTO `ventas` (`id_venta`, `id_tarima`, `id_usuario`, `cantidad`, `precio_unitario`, `cliente_texto`, `telefono`, `direccion_entrega`, `referencias`, `fecha`) VALUES
(1, 1, 2, 3, 150.00, 'Publico General', NULL, NULL, NULL, '2026-11-06 10:00:00'),
(2, 2, 3, 2, 170.00, 'Publico General', NULL, NULL, NULL, '2026-11-06 11:00:00'),
(3, 3, 2, 4, 230.00, 'Cliente mostrador', NULL, NULL, NULL, '2026-11-07 12:00:00'),
(4, 4, 4, 1, 270.00, 'Publico General', NULL, NULL, NULL, '2026-11-08 13:00:00'),
(5, 1, 5, 2, 150.00, 'Cliente mostrador', NULL, NULL, NULL, '2026-11-09 14:00:00'),
(6, 1, 1, 3, 150.00, 'Maria', NULL, NULL, NULL, '2026-11-24 21:05:54'),
(7, 6, 6, 5, 250.00, 'Cliente de prueba', '0000000000', 'Calle Ejemplo 25, Colonia Prueba, Hidalgo', 'Entrega de prueba, no realizar envio', '2026-12-08 01:14:13'),
(8, 6, 6, 15, 250.00, 'Maria', '0000000000', 'Calle 20', 'Azul', '2026-12-08 01:17:49'),
(9, 1, 1, 2, 150.00, 'Cliente Prueba Frecuente', '0000000000', 'Calle de prueba 123', 'Prueba del sistema', '2026-12-08 02:35:14'),
(10, 1, 1, 3, 150.00, 'Cliente Prueba Frecuente', '0000000000', 'Calle de prueba 123', 'Segunda prueba del sistema', '2026-12-08 02:38:21'),
(11, 7, 6, 5, 280.00, 'Cliente de prueba', '0000000000', 'Calle de prueba 123', 'Domicilio de prueba', '2026-12-08 04:06:02');

--
-- Disparadores `ventas`
--
DELIMITER $$
CREATE TRIGGER `trg_ventas_validar_stock` BEFORE INSERT ON `ventas` FOR EACH ROW BEGIN
    DECLARE stock_actual INT DEFAULT 0;
    SELECT
        t.inventario_inicial
        + COALESCE((SELECT SUM(a.cantidad) FROM altas a WHERE a.id_tarima = NEW.id_tarima), 0)
        - COALESCE((SELECT SUM(v.cantidad) FROM ventas v WHERE v.id_tarima = NEW.id_tarima), 0)
    INTO stock_actual
    FROM tarimas t
    WHERE t.id_tarima = NEW.id_tarima;

    IF NEW.cantidad > stock_actual THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Venta rechazada: no hay existencias suficientes';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Estructura Stand-in para la vista `vista_existencias`
-- (Véase abajo para la vista actual)
--
CREATE TABLE `vista_existencias` (
`id_tarima` int(11)
,`codigo` varchar(20)
,`tipo` varchar(30)
,`descripcion` varchar(150)
,`precio` decimal(10,2)
,`existencias` decimal(34,0)
,`estado_disponibilidad` enum('Disponible','No disponible')
,`activo` tinyint(1)
);

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `altas`
--
ALTER TABLE `altas`
  ADD PRIMARY KEY (`id_alta`),
  ADD KEY `fk_altas_tarimas` (`id_tarima`),
  ADD KEY `fk_altas_usuarios` (`id_usuario`);

--
-- Indices de la tabla `tarimas`
--
ALTER TABLE `tarimas`
  ADD PRIMARY KEY (`id_tarima`),
  ADD UNIQUE KEY `codigo` (`codigo`);

--
-- Indices de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`id_usuario`),
  ADD UNIQUE KEY `usuario` (`usuario`),
  ADD UNIQUE KEY `correo` (`correo`);

--
-- Indices de la tabla `ventas`
--
ALTER TABLE `ventas`
  ADD PRIMARY KEY (`id_venta`),
  ADD KEY `fk_ventas_tarimas` (`id_tarima`),
  ADD KEY `fk_ventas_usuarios` (`id_usuario`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `altas`
--
ALTER TABLE `altas`
  MODIFY `id_alta` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `tarimas`
--
ALTER TABLE `tarimas`
  MODIFY `id_tarima` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  MODIFY `id_usuario` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT de la tabla `ventas`
--
ALTER TABLE `ventas`
  MODIFY `id_venta` int(11) NOT NULL AUTO_INCREMENT;

-- --------------------------------------------------------

--
-- Estructura para la vista `vista_existencias`
--
DROP TABLE IF EXISTS `vista_existencias`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `vista_existencias`  AS SELECT `t`.`id_tarima` AS `id_tarima`, `t`.`codigo` AS `codigo`, `t`.`tipo` AS `tipo`, `t`.`descripcion` AS `descripcion`, `t`.`precio` AS `precio`, `t`.`inventario_inicial`+ coalesce(`a`.`total_altas`,0) - coalesce(`v`.`total_ventas`,0) AS `existencias`, `t`.`estado_disponibilidad` AS `estado_disponibilidad`, `t`.`activo` AS `activo` FROM ((`tarimas` `t` left join (select `altas`.`id_tarima` AS `id_tarima`,sum(`altas`.`cantidad`) AS `total_altas` from `altas` group by `altas`.`id_tarima`) `a` on(`a`.`id_tarima` = `t`.`id_tarima`)) left join (select `ventas`.`id_tarima` AS `id_tarima`,sum(`ventas`.`cantidad`) AS `total_ventas` from `ventas` group by `ventas`.`id_tarima`) `v` on(`v`.`id_tarima` = `t`.`id_tarima`)) ;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `altas`
--
ALTER TABLE `altas`
  ADD CONSTRAINT `fk_altas_tarimas` FOREIGN KEY (`id_tarima`) REFERENCES `tarimas` (`id_tarima`),
  ADD CONSTRAINT `fk_altas_usuarios` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`);

--
-- Filtros para la tabla `ventas`
--
ALTER TABLE `ventas`
  ADD CONSTRAINT `fk_ventas_tarimas` FOREIGN KEY (`id_tarima`) REFERENCES `tarimas` (`id_tarima`),
  ADD CONSTRAINT `fk_ventas_usuarios` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
