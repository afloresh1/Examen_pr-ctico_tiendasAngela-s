# language: es
Característica: Traslado de prendas RQU-02

  Escenario: Recibir el traslado de un puesto
    Dado que el origen tiene 8 prendas y el destino tiene 1
    Cuando el origen reserva 3 prendas y el destino confirma la recepción
    Entonces quedan 5 prendas en origen y 4 en destino y se registran ambos responsables
