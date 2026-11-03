<?php

declare(strict_types=1);

/** Prueba del limpiador de texto enriquecido: no necesita base de datos. Uso: php tests/rich_text.php */
use JuegosTenerife\Services\Support\RichText;

require dirname(__DIR__) . '/vendor/autoload.php';

$checks = 0;

function check(string $description, string $actual, string $expected): void
{
    global $checks;
    if ($actual !== $expected) {
        throw new RuntimeException("$description\n  esperado: $expected\n  obtenido: $actual");
    }
    $checks++;
    echo "OK $description\n";
}

check('Conserva negrita, cursiva, subrayado y listas',
    RichText::sanitize('<p>Una <strong>lucha</strong> <em>corrida</em> <u>antigua</u></p><ul><li>Uno</li></ul><ol><li>Dos</li></ol>'),
    '<p>Una <strong>lucha</strong> <em>corrida</em> <u>antigua</u></p><ul><li>Uno</li></ul><ol><li>Dos</li></ol>');
check('Convierte b, i y div en sus equivalentes',
    RichText::sanitize('<div><b>Negrita</b> e <i>itálica</i></div>'),
    '<p><strong>Negrita</strong> e <em>itálica</em></p>');
check('Quita atributos, estilos y etiquetas de Word, pero no su texto',
    RichText::sanitize('<p class="MsoNormal" style="color:red"><span style="font-family:Calibri"><o:p>Texto</o:p> <font face="x">pegado</font></span></p>'),
    '<p>Texto pegado</p>');
check('Elimina scripts e imágenes con su contenido activo',
    RichText::sanitize('<p>Hola<script>alert(1)</script><img src=x onerror=alert(1)><style>p{}</style></p>'),
    '<p>Hola</p>');
check('Solo admite enlaces http, https y mailto',
    RichText::sanitize('<p><a href="javascript:alert(1)" onclick="x">malo</a> <a href="https://ejemplo.es" target="_self">bueno</a></p>'),
    '<p>malo <a href="https://ejemplo.es" target="_blank" rel="noopener">bueno</a></p>');
check('Agrupa el texto suelto en párrafos y descarta los vacíos',
    RichText::sanitize('Texto suelto con <em>cursiva</em><p></p><p><br></p><p>Otro</p>'),
    '<p>Texto suelto con <em>cursiva</em></p><p>Otro</p>');
check('Escapa los caracteres especiales del texto',
    RichText::sanitize('<p>5 &lt; 6 &amp; "comillas"</p>'),
    '<p>5 &lt; 6 &amp; "comillas"</p>');
check('Convierte texto plano antiguo en párrafos y saltos de línea',
    RichText::normalize("Primer párrafo\ncon salto\n\nSegundo <párrafo>"),
    '<p>Primer párrafo<br>con salto</p><p>Segundo &lt;párrafo&gt;</p>');
check('El texto plano vacío no genera párrafos', RichText::normalize("  \n "), '');
check('Obtiene texto plano para la meta descripción',
    RichText::plain('<p>Uno <em>dos</em></p><p>tres&amp;cuatro</p>'),
    'Uno dos tres&cuatro');

echo "$checks comprobaciones correctas.\n";
