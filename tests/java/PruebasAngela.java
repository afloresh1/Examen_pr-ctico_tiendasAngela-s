import java.net.URI;
import java.net.URLDecoder;
import java.net.http.HttpClient;
import java.net.http.HttpRequest;
import java.net.http.HttpResponse;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.time.Duration;
import java.util.HashMap;
import java.util.Map;
import java.util.UUID;
import java.util.regex.Pattern;
import java.util.stream.Collectors;

class PruebasAngela {
    static final HttpClient HTTP = HttpClient.newBuilder()
        .version(HttpClient.Version.HTTP_1_1).connectTimeout(Duration.ofSeconds(5)).build();
    static final URI BASE = URI.create(System.getenv().getOrDefault("ANGELA_TEST_URL", "http://127.0.0.1:8080/"));

    static class Sesion {
        final Map<String, String> cookies = new HashMap<>();

        String enviar(String metodo, String ruta, String datos, int esperado) throws Exception {
            var req = HttpRequest.newBuilder(BASE.resolve("/api/" + ruta))
                .timeout(Duration.ofSeconds(15)).header("Accept", "application/json");
            if (!cookies.isEmpty()) {
                req.header("Cookie", cookies.entrySet().stream()
                    .map(c -> c.getKey() + "=" + c.getValue()).collect(Collectors.joining("; ")));
            }
            if (cookies.containsKey("XSRF-TOKEN")) {
                req.header("X-XSRF-TOKEN", URLDecoder.decode(
                    cookies.get("XSRF-TOKEN").replace("+", "%2B"), StandardCharsets.UTF_8));
            }
            if (datos != null) req.header("Content-Type", "application/json");
            var cuerpo = datos == null ? HttpRequest.BodyPublishers.noBody() : HttpRequest.BodyPublishers.ofString(datos);
            var respuesta = HTTP.send(req.method(metodo, cuerpo).build(), HttpResponse.BodyHandlers.ofString());
            for (String header : respuesta.headers().allValues("set-cookie")) {
                String cookie = header.split(";", 2)[0];
                String[] partes = cookie.split("=", 2);
                if (partes.length == 2) cookies.put(partes[0], partes[1]);
            }
            comprobar(respuesta.statusCode() == esperado,
                metodo + " " + ruta + " esperaba " + esperado + " y recibió " + respuesta.statusCode());
            return respuesta.body();
        }

        String get(String ruta) throws Exception {
            return enviar("GET", ruta, null, 200);
        }

        String post(String ruta, String datos) throws Exception {
            return enviar("POST", ruta, datos, 200);
        }
    }

    record Prenda(int id, String sku) {}

    static void comprobar(boolean resultado, String mensaje) {
        if (!resultado) throw new AssertionError(mensaje);
    }

    static String campo(String json, String nombre) {
        var patron = Pattern.compile("\"" + Pattern.quote(nombre) + "\"\\s*:\\s*(?:\"([^\"\\\\]*)\"|(-?\\d+|true|false))");
        var hallazgo = patron.matcher(json);
        comprobar(hallazgo.find(), "Falta el campo " + nombre);
        return hallazgo.group(1) == null ? hallazgo.group(2) : hallazgo.group(1);
    }

    static void esperar(String json, String nombre, Object esperado) {
        comprobar(campo(json, nombre).equals(esperado.toString()), nombre + " debe ser " + esperado);
    }

    static Sesion login(String correo, String clave) throws Exception {
        comprobar(correo != null && clave != null, "Configura la cuenta local de pruebas.");
        var sesion = new Sesion();
        sesion.enviar("GET", "csrf", null, 204);
        sesion.post("login", "{\"email\":%s,\"password\":%s}".formatted(json(correo), json(clave)));
        return sesion;
    }

    static String json(String value) {
        return "\"" + value.replace("\\", "\\\\").replace("\"", "\\\"")
            .replace("\r", "\\r").replace("\n", "\\n").replace("\t", "\\t") + "\"";
    }

    static Sesion vendedora(Sesion admin, int puesto) throws Exception {
        String correo = "qa-" + UUID.randomUUID() + "@example.test";
        String ficha = admin.post("staff", """
            {"name":"Vendedora QA","email":"%s","role":"seller","role_id":1,"locations":[%d],"active":true}
            """.formatted(correo, puesto));
        String temporal = campo(ficha, "temporary_password");
        var sesion = login(correo, temporal);
        sesion.post("password", """
            {"current_password":"%s","password":"ClaveLocal-Prueba87","password_confirmation":"ClaveLocal-Prueba87"}
            """.formatted(temporal));
        return sesion;
    }

    static Prenda prenda(Sesion admin, int soles) throws Exception {
        String sku = "QA-" + UUID.randomUUID().toString().substring(0, 18);
        String fila = admin.post("products", """
            {"sku":"%s","name":"Prenda %s","category":"Pruebas","size":"M","color":"Blanco",
             "price":%d,"cost":0,"threshold":1,"promo_percent":0,"public":false,"active":true,"featured_size":false}
            """.formatted(sku, sku, soles * 100));
        return new Prenda(Integer.parseInt(campo(fila, "id")), sku);
    }

    static void ingresar(Sesion admin, Prenda prenda, int puesto, int cantidad) throws Exception {
        admin.post("inventory", """
            {"location_id":%d,"product_id":%d,"kind":"entry","quantity":%d,"reason":"Stock de prueba"}
            """.formatted(puesto, prenda.id(), cantidad));
    }

    static String stock(Sesion admin, Prenda prenda, int puesto) throws Exception {
        return admin.get("inventory?location_id=" + puesto + "&q=" + prenda.sku());
    }

    static void caja(Sesion admin, Sesion local) throws Exception {
        admin.post("cash/open", "{\"location_id\":1,\"opening\":10000}");
        esperar(local.get("cash"), "open", true);
        local.enviar("POST", "cash/close", "{\"location_id\":1,\"counted\":10000}", 403);
        esperar(admin.post("cash/close", "{\"location_id\":1,\"counted\":10000}"), "difference", 0);
        esperar(local.get("cash"), "open", false);
    }

    static void venta(Sesion admin, Sesion local) throws Exception {
        Prenda blusa = prenda(admin, 50);
        Prenda pantalon = prenda(admin, 80);
        ingresar(admin, blusa, 1, 4);
        ingresar(admin, pantalon, 1, 4);
        admin.post("cash/open", "{\"location_id\":1,\"opening\":10000}");
        try {
            String plantilla = """
                {"request_id":"%s","kind":"receipt","payment_method_id":1,
                 "items":[{"product_id":%d,"quantity":2},{"product_id":%d,"quantity":%d}]}
                """;
            local.enviar("POST", "sales", plantilla.formatted(UUID.randomUUID(), blusa.id(), pantalon.id(), 5), 422);
            esperar(stock(admin, blusa, 1), "available", 4);
            esperar(stock(admin, pantalon, 1), "available", 4);
            String cobro = local.post("sales", plantilla.formatted(UUID.randomUUID(), blusa.id(), pantalon.id(), 1));
            esperar(cobro, "total", 18000);
            long lineas = Pattern.compile("\"product_id\"\\s*:").matcher(cobro).results().count();
            comprobar(lineas == 2, "La venta debe contener dos líneas de prendas.");
            esperar(stock(admin, blusa, 1), "available", 2);
            esperar(stock(admin, pantalon, 1), "available", 3);
        } finally {
            int efectivo = Integer.parseInt(campo(admin.get("cash?location_id=1"), "expected"));
            admin.post("cash/close", "{\"location_id\":1,\"counted\":%d}".formatted(efectivo));
        }
    }

    static void traslado(Sesion admin, Sesion origen, Sesion destino) throws Exception {
        Prenda prenda = prenda(admin, 40);
        ingresar(admin, prenda, 2, 8);
        ingresar(admin, prenda, 1, 1);
        String pedido = destino.post("transfers", """
            {"product_id":%d,"from_id":2,"to_id":1,"quantity":3}
            """.formatted(prenda.id()));
        String ruta = "transfers/" + campo(pedido, "id");
        origen.post(ruta + "/send", "{}");
        esperar(stock(admin, prenda, 2), "reserved", 3);
        destino.post(ruta + "/receive", "{\"received\":3}");
        esperar(stock(admin, prenda, 2), "available", 5);
        esperar(stock(admin, prenda, 1), "available", 4);
        String historial = admin.get("transfers?q=" + prenda.sku());
        comprobar(Integer.parseInt(campo(historial, "sent_by")) > 0, "Falta la persona que despachó.");
        comprobar(Integer.parseInt(campo(historial, "received_by")) > 0, "Falta la persona que recibió.");
        comprobar(!campo(historial, "sent_at").isBlank() && !campo(historial, "received_at").isBlank(),
            "Faltan las horas de despacho y recepción.");
    }

    interface Prueba { void ejecutar() throws Exception; }

    static void verificar(String archivo, String escenario, Prueba prueba) throws Exception {
        String feature = Files.readString(Path.of("tests", "features", archivo));
        comprobar(feature.contains("Escenario: " + escenario), "Falta el escenario " + escenario);
        prueba.ejecutar();
        System.out.println("OK " + escenario);
    }

    public static void main(String[] args) throws Exception {
        comprobar("127.0.0.1".equals(BASE.getHost()) || "localhost".equals(BASE.getHost()),
            "Estas pruebas solo se ejecutan en una instalación local desechable.");
        var admin = login(System.getenv("ANGELA_TEST_EMAIL"), System.getenv("ANGELA_TEST_PASSWORD"));
        var puesto1 = vendedora(admin, 1);
        var puesto2 = vendedora(admin, 2);
        verificar("caja.feature", "Cuadrar la caja de un puesto", () -> caja(admin, puesto1));
        verificar("ventas.feature", "Registrar una venta multiprenda", () -> venta(admin, puesto1));
        verificar("traslados.feature", "Recibir el traslado de un puesto", () -> traslado(admin, puesto2, puesto1));
    }
}
