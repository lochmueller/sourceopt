<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

class IndenterTest extends \PHPUnit\Framework\TestCase
{
    public function testInvalidSetupOption(): void
    {
        $this->expectException(\Gajus\Dindent\Exception\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unrecognized option.');
        new \Gajus\Dindent\Indenter(['foo' => 'bar']);
    }

    public function testIndentCustomCharacter(): void
    {
        $indenter = new \Gajus\Dindent\Indenter(['indentation_character' => 'X']);

        $indented = $indenter->indent('<p><p></p></p>');

        $expected_output = '<p>X<p></p></p>';

        $this->assertSame($expected_output, str_replace("\n", '', $indented));
    }

    public function testOneLineNoIndent(): void
    {
        $indenter = new \Gajus\Dindent\Indenter(['indentation_character' => null]);

        $indented = $indenter->indent("\n<p>\n  <p></p>\n</p>\n\n");

        $expected_output = '<p><p></p></p>';

        $this->assertSame($expected_output, $indented);
    }

    #[DataProvider('protectedContentProvider')]
    public function testIndentKeepsProtectedContentLiteral(string $input, string $needle): void
    {
        $indenter = new \Gajus\Dindent\Indenter();

        // `$n`, `${n}` and `\` in protected content must not be treated as regex backreferences
        $this->assertStringContainsString($needle, $indenter->indent($input));
    }

    /** @return array<string, array{string, string}> */
    public static function protectedContentProvider(): array
    {
        return [
            'dollar backreference in pre' => [
                '<div><pre>echo $1; $price = "$19.90";</pre></div>',
                'echo $1; $price = "$19.90";',
            ],
            'backslash in pre' => [
                '<div><pre>$path = "a\\\\b";</pre></div>',
                '$path = "a\\\\b";',
            ],
            'dollar and backslash in script' => [
                "<div>\n<script>const re = /\\d+/; let p = '\$20'; let q = `\${2}0`;</script>\n</div>",
                "const re = /\\d+/; let p = '\$20'; let q = `\${2}0`;",
            ],
            'escape sequence in style' => [
                "<div>\n<style>q::before { content: \"\\201C\"; }</style>\n</div>",
                'content: "\\201C";',
            ],
            'dollar in comment' => [
                '<div><!-- price is $1 or ${2} and a\\\\b --></div>',
                'price is $1 or ${2} and a\\\\b',
            ],
        ];
    }

    public function testIndentKeepsTrailingMultibyteCharactersIntact(): void
    {
        $indenter = new \Gajus\Dindent\Indenter();

        // `à` (C3 A0) or U+00A0 (C2 A0) at the end of a line must not be half-stripped into invalid UTF-8
        $indented = $indenter->indent("<p>a\u{00A0}b\u{00A0}\nà\n</p>");

        $this->assertTrue(mb_check_encoding($indented, 'UTF-8'));
        $this->assertStringContainsString("a\u{00A0}b", $indented);
        $this->assertStringContainsString('à', $indented);
    }

    #[DataProvider('reusedInstanceProvider')]
    public function testIndentResetsTemporaryReplacementsBetweenCalls(
        string $firstInput,
        string $secondInput,
        string $firstContent,
        string $secondContent,
    ): void {
        $indenter = new \Gajus\Dindent\Indenter();

        $this->assertStringContainsString($firstContent, $indenter->indent($firstInput));

        $secondOutput = $indenter->indent($secondInput);

        $this->assertStringContainsString($secondContent, $secondOutput);
        $this->assertStringNotContainsString($firstContent, $secondOutput);
    }

    /** @return array<string, array{string, string, string, string}> */
    public static function reusedInstanceProvider(): array
    {
        return [
            'inline element' => [
                '<p><span>first inline content</span></p>',
                '<p><span>second inline content</span></p>',
                'first inline content',
                'second inline content',
            ],
            'preformatted element' => [
                '<pre>first preformatted content</pre>',
                '<pre>second preformatted content</pre>',
                'first preformatted content',
                'second preformatted content',
            ],
            'comment' => [
                '<div><!-- first comment content --></div>',
                '<div><!-- second comment content --></div>',
                'first comment content',
                'second comment content',
            ],
            'script element' => [
                '<script>const firstScriptContent = true;</script>',
                '<script>const secondScriptContent = true;</script>',
                'firstScriptContent',
                'secondScriptContent',
            ],
            'style element' => [
                '<style>.first-style-content { color: red; }</style>',
                '<style>.second-style-content { color: blue; }</style>',
                'first-style-content',
                'second-style-content',
            ],
        ];
    }

    #[DataProvider('inlineWhitespaceProvider')]
    public function testIndentPreservesWhitespaceAroundInlineElements(string $input, string $expected_output): void
    {
        $indenter = new \Gajus\Dindent\Indenter();

        $this->assertSame($expected_output, $indenter->indent($input));
    }

    /** @return array<string, array{string, string}> */
    public static function inlineWhitespaceProvider(): array
    {
        return [
            'space between two inline elements' => [
                '<p><b>a</b> <i>b</i></p>',
                '<p><b>a</b> <i>b</i></p>',
            ],
            'space between inline elements in text' => [
                '<p>Hello <b>world</b> <i>again</i></p>',
                '<p>Hello <b>world</b> <i>again</i></p>',
            ],
            'whitespace inside inline element' => [
                '<p>a<span> x </span>b</p>',
                '<p>a <span>x</span> b</p>',
            ],
        ];
    }

    #[DataProvider('indentProvider')]
    public function testIndent(string $name): void
    {
        $indenter = new \Gajus\Dindent\Indenter();

        $input = file_get_contents(__DIR__ . '/sample/input/' . $name . '.html');
        $expected_output = file_get_contents(__DIR__ . '/sample/output/' . $name . '.html');

        assert($input !== false);
        assert($expected_output !== false);

        $this->assertSame($expected_output, $indenter->indent($input));
    }

    /** @return array<int, array<int, string>> */
    public static function indentProvider(): array
    {
        return array_map(function ($e) {
            return [pathinfo($e, \PATHINFO_FILENAME)];
        }, glob(__DIR__ . '/sample/input/*.html') ?: []);
    }
}
