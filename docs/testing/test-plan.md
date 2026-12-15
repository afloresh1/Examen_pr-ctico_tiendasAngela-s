# Plan de pruebas

La suite Java verifica una venta con dos líneas y la conservación del stock ante un rechazo, un traslado entre puestos y el cuadre de caja con acceso por rol.

GitHub Actions prepara una base MySQL de prueba y ejecuta desde la raíz:

```powershell
java tests/java/PruebasAngela.java
```

Para ejecutarla en local hace falta Java 21 y una instalación de prueba nueva de Angela en el puerto 8080. Configura `ANGELA_TEST_EMAIL` y `ANGELA_TEST_PASSWORD` con una cuenta superadministradora de esa instalación. Los casos crean sus propios datos. La suite enlaza los tres escenarios por nombre.
