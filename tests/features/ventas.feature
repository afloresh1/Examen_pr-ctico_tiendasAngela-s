# language: es
Característica: Venta de varias prendas RQU-01

  Escenario: Registrar una venta multiprenda
    Dado que el puesto 1 tiene caja abierta y hay 4 blusas de S/ 50 y 4 pantalones de S/ 80
    Cuando la vendedora cobra dos blusas y un pantalón
    Entonces se registra una venta de S/ 180 y quedan 2 blusas y 3 pantalones
