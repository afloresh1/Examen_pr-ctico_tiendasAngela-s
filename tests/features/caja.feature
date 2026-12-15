# language: es
Característica: Caja por puesto RQU-03

  Escenario: Cuadrar la caja de un puesto
    Dado que el superadministrador abre caja con S/ 100 y no hay movimientos
    Cuando se cierra la caja con S/ 100
    Entonces la diferencia es cero y la vendedora ve que la caja está cerrada
