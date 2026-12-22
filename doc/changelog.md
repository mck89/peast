Changelog
==========

#### 1.19.0
* __BC break__: each parser instance now parses its source only once. Calling `parse` again returns the same `Program` node returned by the first call (or throws the same exception if it failed), instead of silently returning an empty or partial program. Calling `tokenize` and then `parse` gives both tokens and AST scanning the source only once, while calling `tokenize` after `parse` throws an exception. Since the parser keeps a reference to the AST, the tree is released from memory only when the parser instance is released
* __BC break__: directives, like `"use strict"`, are now represented by their own `Directive` node according to ESTree spec instead of the generic `ExpressionStatement`. `Directive` class still inherits from `ExpressionStatement` and the structure doesn't change, so the only difference is when you call `getType` on the directive.
* __BC break__: `Traverser::traverse` now allows to remove or replace the starting node, instead of always returning it. When it's replaced the replacement node will be returned, when it's removed null will be returned. The `traverse` method of nodes still returns the node on which it is called
* __BC break__: `NumericLiteral::setFormat` now throws an exception when the value cannot be represented in the requested format, that is when binary, octal or hexadecimal format is requested for non-integer, infinite or NaN values, instead of producing a wrong raw value or a PHP error. For the same values `NumericLiteral::setValue` switches the format to decimal. Fixed also the raw value generated for negative numbers (e.g. `-0x1` instead of `0xffffffffffffffff`) and for integers larger than `PHP_INT_MAX`
* __BC break__: the `bigint` property of `BigIntLiteral` (returned by `getBigint` and exported in the JSON of the AST) now contains only the decimal digits of the number, according to ESTree spec, instead of the raw value: for example, for `0x1F_0n` it is `"496"` instead of `"0x1F_0n"`. `getValue` and `getRaw` still return the raw value. `setBigint` accepts an integer or a string in any BigInt literal form, with or without the `n` suffix, and sets the raw value accordingly. `setValue`, `setRaw` and `setBigint` now throw an exception when the value is not a valid BigInt literal
* __BC break__: JSX attribute strings and JSX text are now decoded according to JSX rules: escape sequences in attribute strings are no longer interpreted (e.g. the value of `<a b="C:\new"/>` is `C:\new` instead of containing a newline) and HTML entities are decoded both in attribute strings and in JSX text (e.g. the value of `&amp;` is `&`). The raw value doesn't change. When the value is changed, the raw value is generated using entities instead of escape sequences, so it's always valid JSX code. Strings in JSX attributes are still `StringLiteral` nodes: the new `setJSX` and `isJSX` methods control this behaviour and `JSXAttribute::setValue` enables it automatically
* __BC break__: `NumericLiteral::setValue` now generates `NaN`, `Infinity` and `-Infinity` as raw value for NaN and infinite values, instead of `NAN`, `INF` and `-INF` that are not valid JavaScript. This also fixes the PHP 8.5 warning "unexpected NAN value was coerced to string"
* __BC break__: `else if` chains are now rendered without nesting each `if` statement in a new block, so the output of `PrettyPrint` and `Expanded` formatters changes for every `else if`. The nested rendering also produced an output whose size grew quadratically with the length of the chain. The behaviour is controlled by the new `flattenElseIf` property of formatters, enabled by default, that can be changed using the `setFlattenElseIf` method: set it to false to restore the previous rendering
* Fixed bug that allowed multiple sequential numeric separators to appear in a number
* Fixed bug that allowed invalid multiline regexps
* Implemented missing validation for exponentiation operator that allowed invalid unary operators before it
* Fixed validations in strings and templates escape sequences
* Introduced basic labels validation in labelled, continue and return statements
* Fixed bug where invalid statements were allowed inside class static block
* Fixed bug where invalid characters were allowed after numbers in some edge cases
* Fixed bug where object shorthand properties with initializer were allowed outside patterns
* Fixed multiple bugs that allowed invalid assignment and update targets
* Introduced validations of new.target and super calls usage
* Fixed bug where delete was allowed on parenthesized identifiers in strict mode and on private class members
* Improved parser context handling by cloning it only when required and making sure the context restoration mechanism works also when an exception is thrown
* Performance improvements and memory usage reduction in parser, traverser, selector and renderer
* Fixed bug where BigInt literals with leading zeros were accepted
* Fixed bug where with statements were accepted in strict mode code
* Fixed bug where async functions were accepted as body of labelled statements and as the single instruction of an if statement with no brackets
* Fixed bug where `eval` and `arguments` were accepted as binding names in strict mode code
* Fixed bug where new expressions without arguments were accepted when the callee contains an optional chain (e.g. `new a?.b`)
* Fixed bug where expression statements starting with `async` (e.g. `async (x) => x`, `async()`, `async;`) were rejected and arrow functions with a single parameter named `async` (`async => 1`) could not be parsed
* Fixed bugs in identifiers with unicode escape sequences: reserved words written with escapes (e.g. `var \u0076ar`) were accepted as identifiers, numeric separators were allowed inside escapes (e.g. `\u{6_1}`) and escapes of invalid characters or code points greater than `0x10FFFF` were silently discarded
* Fixed bug where `yield` expressions were allowed in generator parameters (e.g. `function* g(x = yield) {}`) and `await` expressions were allowed in async function parameters (e.g. `async function f(x = await 1) {}`), also in arrow function parameters inside generators and async functions
* Fixed bug where `let` was allowed as a name in let, const and using declarations
* Fixed bugs in explicit resource management: `for (using of x)` was rejected while `for (using of of x)` was accepted, and using declarations were allowed directly inside `case` and `default` clauses
* Fixed bug where invalid class constructors were accepted (duplicate constructors, getters, setters, generators and async methods named `constructor`, fields named `constructor` and elements named `#constructor`) and where getters, setters and static methods named `constructor` had the `constructor` kind
* Fixed bug where unescaped `>` and `}` characters were allowed in JSX text
* Fixed exponential parsing time with nested parenthesized expressions such as `(a=(a=(a=b)))`: arrow function parameters are now parsed using a cover grammar instead of backtracking
* Implemented regexp flags validation
* Fixed PHP 8.6 deprecation warning raised when parsing hexadecimal, octal or binary numbers and unicode escape sequences larger than PHP_INT_MAX
* Fixed bug where the text of empty comments (e.g. `//`, `#!`, `<!--`, `-->`) was `false` instead of an empty string on PHP 5
* Fixed bugs in `setValue` of `TemplateElement` and `StringLiteral` that produced invalid code or changed the value: in templates the raw value included the backticks, line terminators became line continuations and `${` was not escaped; in strings line terminators became line continuations, now they are converted to `\n`, `\r`, `\u2028` and `\u2029` (NUL is converted to `\x00`)
* Fixed decoding of legacy octal escape sequences (e.g. `"\0"`, `"\1"`, `"\377"`) and of line continuations with CRLF, U+2028 and U+2029 in string literals
* Invalid digit escape sequences in tagged templates (e.g. ``tag`\8` ``, ``tag`\12` ``) are now kept as they are in the cooked value, like the other invalid escape sequences (e.g. `\uG`): previously `\8` and `\9` were converted to the digit and sequences like `\12` were decoded as octal escapes. According to the specification the cooked value is undefined in these cases
* Lone surrogate escape sequences (e.g. `"\uD800"`) in strings and templates are now decoded as the replacement character U+FFFD: previously they produced invalid UTF-8 (CESU-8 bytes) in the node value, so `json_encode` of the AST failed. The raw value is unchanged
* Fixed bug where static class methods, accessors and fields named `prototype` were allowed
* Fixed bug where hexadecimal numbers containing digits (e.g. `0x1F`) were not recognized in selectors
* Fixed bug where invalid regexps in selectors attributes emitted warnings and regexp runtime errors were silently ignored: a `Selector\Exception` is now thrown. Fixed escaping of `#` in string attribute comparisons on PHP < 7.3
* Fixed bug in selector where `^=`, `$=` and `*=` attribute comparisons on nodes or arrays (e.g. `[callee^="f"]`) threw a `TypeError` instead of not matching, and where `$=` and `=` comparisons ignored a final newline in the value
* Fixed bug where U+2E2F (VERTICAL TILDE) was accepted as part of an identifier
* Fixed bug where await expressions, for-await statements and "await using" declarations were allowed inside class static blocks
* Fixed bug where "arguments" was allowed inside class field initializers and class static blocks
* Fixed wrong start position of class fields with computed names
* Fixed bug where dynamic imports were accepted as callee of new expressions without parentheses (e.g. `new import("a")`)
* Fixed bug where super calls were accepted as callee of new expressions without parentheses (e.g. `new super()`)
* Fixed bug where `import.meta` was rejected as callee of new expressions (e.g. `new import.meta.X()`)
* Fixed bug where `let` followed by a new line and `yield` or `await` was accepted inside generators and async functions
* Fixed bug where `eval` and `arguments` were accepted as shorthand properties with initializer in destructuring assignments in strict mode code (e.g. `({ eval = 0 } = {})`)
* Fixed bug in selectors where `:nth-child(0)` and `:nth-last-child(0)` were rejected, and `:nth-child(0n)` and `:nth-last-child(0n)` matched respectively the last and the first child instead of nothing
* Fixed bug where filtering the root node of a query with `:first-child`, `:last-child`, `:nth-child` or `:nth-last-child` threw a `TypeError` instead of not matching
* Fixed bug in selectors where leading spaces and spaces after commas were treated as a descendant combinator in `filter`, `:is` and `:not` (e.g. `:is(Literal, Identifier)`)
* Fixed bug where selectors with trailing spaces or spaces before commas and closing parentheses (e.g. `Literal , Identifier`, `:is( Literal )`) were rejected
* Fixed bug where legacy octal, `\8` and `\9` escape sequences were accepted in directives that precede `"use strict"` (e.g. `function f() { "\1"; "use strict"; }`)
* Fixed bug where an invalid `sourceEncoding` option, or an invalid `encoding` option in queries, threw a `ValueError` on PHP 8: a `Syntax\EncodingException` is now thrown. The same exception is thrown when a PCRE error occurs while splitting a string in characters
* Fixed bug where the parser context was not restored when a PHP `Error` was thrown during the parsing
* Fixed bug where U+30FB (KATAKANA MIDDLE DOT) and U+FF65 (HALFWIDTH KATAKANA MIDDLE DOT) were not allowed in identifiers
* Fixed bug where the closing tag of JSX fragments was not validated, so invalid code like `<></a>` or `<></;` was accepted
* Fixed bug where the `in` operator was rejected inside JSX expressions and spreads when the JSX element was in the head of a `for` statement (e.g. `for (var x = <a b={c in d}/>;;);`)
* Fixed bug where a double trailing comma was accepted in import calls without options (e.g. `import(a,,)`)
* Fixed bug where import attributes were accepted in export declarations without a `from` clause (e.g. `export {a} with {type: "json"}`)
* Fixed bug where object properties with a computed key equal to their value were rendered in shorthand form (e.g. `{[a]: a}` rendered as `{[a]}`)
* Fixed bug where `{__proto__: __proto__}` was rendered as `{__proto__}`, which defines a property instead of setting the prototype
* Fixed bug where shorthand properties whose key or value had been changed after parsing were rendered with an invalid or different code (e.g. `{a=c}` instead of `{a: c}`)
* Fixed exponential rendering time of nested object patterns with default values
* Fixed bug where the renderer removed curly brackets around class and function declarations and around if statements preceded by labels, producing invalid code or binding the else clause to the wrong if, and added curly brackets around lexical declarations inside switch cases, changing their scope
* Fixed bug where comments between the key and the parameters of methods, getters and setters broke the rendered code
* Fixed bug where `await` was accepted as identifier in modules and rejected as identifier in ES2015 and ES2016 scripts
* Fixed bug where reserved words and string literals were accepted as local names in export declarations without a source (e.g. `export {if}`, `export {"a"}`)
* Fixed bug where the `import` keyword was silently discarded when not followed by a parenthesis in expressions (e.g. `import "x"` in scripts or `import a` inside functions)
* Fixed bug where delegating yield expressions without argument (e.g. `yield*`) were accepted and rendered as `yield`
* Fixed bug where `yield` and `await` expressions of the enclosing generator or async function were accepted in class field initializers (e.g. `function* g(){ class A { x = yield } }`)
* Fixed bug where `#field in obj` expressions were rejected when they were not the first operand of a logical or binary expression (e.g. `a && #field in obj`)
* Fixed bug where `break` and `continue` without label were accepted when followed by other code on the same line (e.g. `while(1){ break 1 }`)
* Fixed bug where a semicolon on the line after a statement was parsed as an empty statement, rejecting valid code (e.g. `if(a) b\n;else c`), and where a missing semicolon was accepted in the head of `for` statements with `let`, `const` or `using` declarations
* Fixed bug where async methods whose name is a string literal spanning multiple lines (e.g. `{async 'a\` + newline + `b'(){}}`) were rejected
* Fixed bugs in numbers with a leading zero: legacy octal numbers with a decimal or exponent part (e.g. `07.5`, `01e1`) and numbers with separators after the leading zero (e.g. `0_1.5`) were accepted, decimal numbers with a leading zero (e.g. `09.5`) were accepted in strict mode, and member access on legacy octal numbers (e.g. `07.toFixed()`) was rejected
* Fixed bug where `let` was accepted at the start of the left-hand side expression of for-await-of statements (e.g. `for await (let.a of b)`)
* Fixed bug where `let` followed by a newline and an object pattern without initializer (e.g. `let` + newline + `{a}`) was accepted as a `let` expression statement followed by a block
* Fixed bug where `get` and `set` followed by a newline and a property name without parameters (e.g. `class A { get` + newline + `a }`) were accepted as two class fields instead of throwing a syntax error
* Fixed bug where `async` used as a shorthand property name in object literals and patterns (e.g. `x = {async}`, `({async} = x)`) was rejected from ES2017 to ES2021
* Fixed bug where JSX attribute strings containing line terminators (e.g. `<a b="x` + newline + `y"/>`) were rejected
* Fixed bug where JSX text following an empty expression container (e.g. `<b>({/* comment */})</b>`, `<b>{} #1</b>`) was parsed as JavaScript code and rejected
* Fixed bug where `export default` followed by an expression starting with `async` (e.g. `export default async () => 1`, `export default async(1)`) was rejected
* Fixed bug where adjacent operators were merged by the renderer changing the code meaning (e.g. `- -a` rendered as `--a`, `a < !--b` rendered as `a<!--b` by the compact formatter)
* Fixed bug where the renderer removed the curly brackets of a block that is the only statement of the program, changing the scope of its declarations (e.g. `{let x=1}` rendered as `let x=1;`)
* Fixed bug where the renderer removed the space between an integer number and the dot of a member expression, generating invalid code (e.g. `1 .a` rendered as `1.a`)
* Fixed bug where the renderer added a superfluous semicolon after exported function and class declarations (e.g. `export function f(){}` rendered as `export function f(){};`), adding a new empty statement on every rendering
* Fixed bugs where rendered comments changed the code: comments before the argument of `return`, `throw` and `yield` that contain or end with a line terminator (they are now rendered after the argument), comments inside or after template literals that were rendered in the template text and `-->` comments rendered in the middle of a line (now rendered as `//` comments)
* Fixed bug where the BOM of UTF-16LE sources was ignored when the `sourceEncoding` option was set to `UTF-16`, and added detection of UTF-32 BOMs (the UTF-32LE BOM was mistaken for the UTF-16LE one)
* Fixed bug where selector attribute operators `<`, `>`, `<=` and `>=` compared values using PHP comparison rules, so the result depended on the PHP version and non numeric strings, booleans and null matched numbers (e.g. `[value>2]` matched the string "abc" on PHP 8). Now numbers are compared only with numbers and numeric strings, strings with strings, and other values never match
* Fixed bug where the source code following a regexp without flags was silently ignored when it contained an invalid token (e.g. `/r/ @ x`)
* Fixed bug where valid regexps containing `}`, a backtick followed by `${` or followed by `*` were rejected in modules and at the start of a statement (e.g. `` x = /`${/ `` or `/=/*2`), because the token after the slash was scanned in advance as normal code
* Fixed bug where invalid escape sequences were accepted after an escaped backslash (e.g. `"\\x\xZZ"`) or in unterminated `\u{` escapes, whose check could also take exponential time
* Fixed bug where `<!--` inside JSX children was treated as an HTML comment in scripts, silently discarding the rest of the line (e.g. `<a>x <!-- c --> y</a>`)
* Fixed wrong locations of some nodes: tagged templates whose tag is a new expression with arguments (e.g. ``new a()`t` ``) started after `new`, let, const and using declarations in the head of a for statement included the `;` and do-while statements did not include the final `;`
* Fixed bug where the value `0` in attribute selectors (e.g. `[value=0]`) threw a "Missing attribute value" exception
* Fixed bug where missing children (e.g. the alternate of an if statement without else) were counted as positions by `:first-child`, `:last-child`, `:nth-child`, `:nth-last-child` and the `+` combinator. Holes in array literals are still counted as positions
* Added support for new An+B syntaxes in `:nth-child` and `:nth-last-child` selectors: negative offsets (`2n-1`), explicit plus signs (`+2`, `+n`) and whitespaces around the offset sign (`2n + 1`)
* Fixed bug where trailing holes in arrays were lost when rendering (e.g. `[a,,]` was rendered as `[a,]`)
* Fixed bug where the parentheses around `let` and `async` on the left side of assignments and for-in/for-of statements were lost when rendering, producing invalid code or a let declaration (e.g. `for((async) of y);` was rendered as `for(async of y);` and `(let[a])=1` as `let[a]=1;`)
* Fixed bug where JSON encoding of the AST failed when it contained numeric literals with infinite value (e.g. `1e999`): their value is now serialized as `null`, like `JSON.stringify` does
* Fixed bug where object methods with a private name (e.g. `({#a(){}})`) threw a PHP `TypeError` instead of a syntax error
* Fixed PHP 8.5 warning "not representable as an int" emitted by `NumericLiteral::setValue` and `NumericLiteral::setRaw` when the value is infinite, NaN or outside the integer range
* Fixed exponential parsing time with nested computed property names in object methods and class elements (e.g. `({[({[a](){}})](){}})`, `class{[class{[a]=1}]=1}`): names are now parsed only once. As a consequence some error messages for invalid code changed
* Fixed exponential parsing time with nested functions in the head of for statements (e.g. `for(var {a=function(){ for(var {b=function(){}} of y); }} of y);`): the head is now parsed only once. As a consequence, comments before a let or const declaration in the head of a for statement are no longer lost and some error messages for invalid code changed
* Fixed bug where comments were lost when associated to nodes discarded by the parser, like the comment before an async arrow function (e.g. `/*c*/ async () => {}`) or before parenthesized targets in destructuring assignments (e.g. `[/*c*/(a)] = x`)
* Fixed bug where the traverser and the selector did not visit the `namespace` and `name` children of `JSXNamespacedName` nodes (e.g. `<ns:el a:b="1"></ns:el>`)
* Fixed bug where, with custom formatters that disable `alwaysWrapBlocks` and render comments, a single line comment after the body of `if` and `do...while` statements absorbed the following `else` and `while` keywords (e.g. `if (a) b; // c` + newline + `else d;`). With the same formatters, statement bodies without curly brackets are now separated by a space instead of the indentation


#### 1.18.4
* Fixed bug where async generator methods and generator function values in object literals were rendered with the generator star in the wrong position

#### 1.18.3
* Removed usage of deprecated function spl_object_hash on PHP 8.6

#### 1.18.2
* Fixed bug where BigInts in hexadecimal, octal and binary forms were rendered with an invalid suffix

#### 1.18.1
* Fixed bug where rendering a "using" or "using await" declaration inside a switch case not always wrap it into brackets

#### 1.18.0
* Added ES2026 parser with no additional features
* Added ES2027 parser and implemented explicit resource management

#### 1.17.7
* Fixed deprecation warning about null array index on PHP 8.5 when parsing trailing comments

#### 1.17.6
* Fixed bug where single BlockStatement where wrongly expanded removing brackets

#### 1.17.5
* Fixed bug when parsing SpreadElement followed by NewExpression between parenthesis

#### 1.17.4
* Fixed warning on PHP 8.5 when handling large numbers

#### 1.17.3
* Fixed compatibility with PHP 8.5

#### 1.17.2
* Fixed bug where `const` declarations were allowed without an initializer

#### 1.17.1
* Fixed bug where `continue` and `break` were allowed outside iteration and `break` statements

#### 1.17.0
* Implemented ES2025 parser with import attributes

#### 1.16.3
* Removed implicitly nullable parameter declarations for PHP 8.4 compatibility

#### 1.16.2
* Fixed bug where a regex that started with `/=` raised a syntax error

#### 1.16.1
* Fixed bug where, in some situations, scanner allowed invalid characters after a slash

#### 1.16.0
* Implemented ES2024 parser, no new syntax features have been introduced
* Fixed bug when parsing sequence expressions using older ES versions

#### 1.15.4
* Fixed rendering of `let` and `const` inside `switch` cases that always require brackets

#### 1.15.3
* Fixed rendering of `let` and `const` inside `if`, `for` and `while` that always require brackets

#### 1.15.2
* Fixed bug where async keyword was lost when rendering an object async method

#### 1.15.1
* Fixed bug on hashbang comment detection

#### 1.15.0
* Implemented ES2022 parser with hashbang comments

#### 1.14.0
* Implemented comments rendering

#### 1.13.11
* Fixed a case of conditional expression parsed as a wrong optional chain

#### 1.13.10
* Added support for php 8.1
* Fixed parsing of multiline template literals in return statements

#### 1.13.9
* Implemented parsing of arbitrary module namespace identifier names

#### 1.13.8
* Fixed identifiers bug introduced in the last release

#### 1.13.7
* Implemented parsing of top level await
* Implemented parsing of `#field in obj` syntax
* Implemented parsing of class static block
* Aligned invalid octal numbers checks to the specification
* __BC break__: identifier tokens' value now report their raw name, this means that unicode escape sequences are reported as they are written in the code, without converting them to their corresponding characters. Identifier nodes have a new property called `rawName` that contains their raw name, including unconverted unicode escape sequences, while the `name` property still contains the converted value as before. Renderer now prints `rawName` for identifiers to prevent automatic conversion of escaped keywords.

#### 1.13.6
* Fixed parsing of adjacent JSX expressions
* Implemented parsing of JSX fragments inside elements

#### 1.13.5
* Fixed parsing of `get` and `set` as property names and class fields
* Fixed parsing of dot after number with exponential notation

#### 1.13.4
* Fixed bug when parsing surrogate pairs in php 7.4+

#### 1.13.3
* Added support for surrogate pairs in strings and templates

#### 1.13.2
* Fixed bug when parsing spread operator inside objects returned by arrow functions

#### 1.13.1
* Major performance improvements to parsing and tokenization

#### 1.13.0
* Implemented ES2022 parser with class fields and private class methods

#### 1.12.0
* Added options array to Traverser constructor and shortcut method on nodes
* Added Query class

#### 1.11.0
* Implemented ES2021 parser with logical assignment operators and numeric separators

#### 1.10.4
* Implemented parsing of coalescing operator
* Implemented parsing of optional chaining
* Fixed bug when parsing a semicolon on a new line after break and continue statements

#### 1.10.3
* Implemented parsing of `import.meta` syntax
* Implemented parsing of BigIntLiteral as objects keys

#### 1.10.2
* Implemented parsing of `export * as ns from "source"` syntax
* Fixed Renderer so that it won't trust computed flag in MemberExpression if property is not an Identifier

#### 1.10.1
* Fixed parsing of semicolon after do-while statement

#### 1.10.0
* Implemented ES2020 parser with dynamic import and BigInt
* Implemented handling of UTF-8 and UTF-16 BOM when parsing the source
* Fixed wrong rendering of unary and update expressions inside binary expressions in compact mode
* __BC break__: major refactoring to delete all parsers except the base one and replace them with new Features classes that specify enabled parser features. This will remove duplicated code and makes the parser easier to extend with new features.

#### 1.9.4
* Handled invalid UTF-8 characters in the source code by throwing an exception or replacing them with a substitution character by setting the new strictEncoding option to false
* Fixed bug when rendering object properties with equal key and value

#### 1.9.3
* Fixed another bug when rendering nested "if" statements with Compact formatter

#### 1.9.2
* Fixed rendering of nested "if" statements with Compact formatter

#### 1.9.1
* Fixed rendering of arrow functions that generates invalid code

#### 1.9
* Added ES2019 parser

#### 1.8.1
* Fixed parsing of regular expressions by disabling scan errors inside them
* Added LSM utility class to handle correctly punctuators and strings stop characters

#### 1.8
* Implemented parsing of JSX syntax

#### 1.7
* Implemented missing features of es2018: object rest and spread, async generators and async iteration

#### 1.6
* Fixed a lot of bugs and now Peast is compatible with all the [ECMAScript official tests](https://github.com/tc39/test262) for the implemented features. You can test Peast against ECMAScript tests using the [peast-test262](https://github.com/mck89/peast-test262) repository.
* Added ES2018 parser

#### 1.5
* Enabled JSON serialization of nodes and tokens using json_encode()
* Added parsing and handling of comments

#### 1.4
* Since EcmaScript dropped support for ES(Number) in favour of ES(Year) versions:
    * `ES6` namespace have been replaced by `ES2015`
    * `Peast::ES2015` method have been added to Peast main class, `Peast::ES6` method still exists to preserve BC and calls `Peast::ES2015` internally
    * `ES7` namespace have been replaced by `ES2016`
    * `Peast::ES2016` method have been added to Peast main class, `Peast::ES7` method still exists to preserve BC and calls `Peast::ES2016` internally
    * `Peast::latest` method have been added to Peast main class to allow parsing with the latest EcmaScript version implemented
* Added ES2017 parser

#### 1.3
* Refactored parser to make it more extensible
* More accurate parsing of identifiers
* Added parsing of HTML comments if source is not a module
* Added some validations:
    * Disallowed legacy octal escape syntax (\07) in templates
    * Disallowed legacy octal escape syntax (\07) in strings if strict mode
    * Disallowed legacy octal syntax (077) for numbers if strict mode
    * Disallowed `delete` followed by single identifiers in strict mode
    * Disallowed labelled function declarations in strict mode
    * Allowed `if (...) function () {}` syntax if not in strict mode
* __BC break__: removed Function_ and Class_ interfaces and traits and replaced them with abstract classes
* __BC break__: if sourceEncoding is not specified, the parser won't try to autodetect it, but will assume UTF-8
* __BC break__: Literal is now an abstract class that is extended by the new classes for literals: StringLiteral, NumericLiteral, BooleanLiteral and NullLiteral

#### 1.2
* Added Renderer class

#### 1.1
* Added Traverser class

#### 1.0
* First release with ES6 and ES7 parsers
