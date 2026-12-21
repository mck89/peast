<?php
namespace Peast\test;

class PeastTest extends TestBase
{
    public function testES2015()
    {
        $this->assertTrue(\Peast\Peast::ES2015("")->getFeatures() instanceof \Peast\Syntax\ES2015\Features);
        $this->assertTrue(\Peast\Peast::ES6("")->getFeatures() instanceof \Peast\Syntax\ES2015\Features);
    }

    public function testES2016()
    {
        $this->assertTrue(\Peast\Peast::ES2016("")->getFeatures() instanceof \Peast\Syntax\ES2016\Features);
        $this->assertTrue(\Peast\Peast::ES7("")->getFeatures() instanceof \Peast\Syntax\ES2016\Features);
    }

    public function testES2017()
    {
        $this->assertTrue(\Peast\Peast::ES2017("")->getFeatures() instanceof \Peast\Syntax\ES2017\Features);
        $this->assertTrue(\Peast\Peast::ES8("")->getFeatures() instanceof \Peast\Syntax\ES2017\Features);
    }

    public function testES2018()
    {
        $this->assertTrue(\Peast\Peast::ES2018("")->getFeatures() instanceof \Peast\Syntax\ES2018\Features);
        $this->assertTrue(\Peast\Peast::ES9("")->getFeatures() instanceof \Peast\Syntax\ES2018\Features);
    }

    public function testES2019()
    {
        $this->assertTrue(\Peast\Peast::ES2019("")->getFeatures() instanceof \Peast\Syntax\ES2019\Features);
        $this->assertTrue(\Peast\Peast::ES10("")->getFeatures() instanceof \Peast\Syntax\ES2019\Features);
    }

    public function testES2020()
    {
        $this->assertTrue(\Peast\Peast::ES2020("")->getFeatures() instanceof \Peast\Syntax\ES2020\Features);
        $this->assertTrue(\Peast\Peast::ES11("")->getFeatures() instanceof \Peast\Syntax\ES2020\Features);
    }

    public function testES2021()
    {
        $this->assertTrue(\Peast\Peast::ES2021("")->getFeatures() instanceof \Peast\Syntax\ES2021\Features);
        $this->assertTrue(\Peast\Peast::ES12("")->getFeatures() instanceof \Peast\Syntax\ES2021\Features);
    }

    public function testES2022()
    {
        $this->assertTrue(\Peast\Peast::ES2022("")->getFeatures() instanceof \Peast\Syntax\ES2022\Features);
        $this->assertTrue(\Peast\Peast::ES13("")->getFeatures() instanceof \Peast\Syntax\ES2022\Features);
    }

    public function testES2023()
    {
        $this->assertTrue(\Peast\Peast::ES2023("")->getFeatures() instanceof \Peast\Syntax\ES2023\Features);
        $this->assertTrue(\Peast\Peast::ES14("")->getFeatures() instanceof \Peast\Syntax\ES2023\Features);
    }

    public function testES2024()
    {
        $this->assertTrue(\Peast\Peast::ES2024("")->getFeatures() instanceof \Peast\Syntax\ES2024\Features);
        $this->assertTrue(\Peast\Peast::ES15("")->getFeatures() instanceof \Peast\Syntax\ES2024\Features);
    }

    public function testES2025()
    {
        $this->assertTrue(\Peast\Peast::ES2025("")->getFeatures() instanceof \Peast\Syntax\ES2025\Features);
        $this->assertTrue(\Peast\Peast::ES16("")->getFeatures() instanceof \Peast\Syntax\ES2025\Features);
    }

    public function testES2026()
    {
        $this->assertTrue(\Peast\Peast::ES2026("")->getFeatures() instanceof \Peast\Syntax\ES2026\Features);
        $this->assertTrue(\Peast\Peast::ES17("")->getFeatures() instanceof \Peast\Syntax\ES2026\Features);
    }

    public function testES2027()
    {
        $this->assertTrue(\Peast\Peast::ES2027("")->getFeatures() instanceof \Peast\Syntax\ES2027\Features);
        $this->assertTrue(\Peast\Peast::ES18("")->getFeatures() instanceof \Peast\Syntax\ES2027\Features);
    }

    public function testLatest()
    {
        $this->assertTrue(\Peast\Peast::latest("")->getFeatures() instanceof \Peast\Syntax\ES2027\Features);
    }

    public function testInvalidVersion()
    {
        $this->expectException('Exception');

        \Peast\Peast::ES("");
    }

    public function testParseTwice()
    {
        $parser = \Peast\Peast::latest("a;b");
        $program = $parser->parse();
        $this->assertCount(2, $program->getBody());
        $this->assertSame($program, $parser->parse());
    }

    public function testTokenizeAfterParse()
    {
        $parser = \Peast\Peast::latest("a;b");
        $parser->parse();

        $exception = null;
        try {
            $parser->tokenize();
        } catch (\Exception $e) {
            $exception = $e;
        }
        $this->assertNotNull($exception);
        $this->assertTrue(strpos($exception->getMessage(), "call tokenize before parse") !== false);
    }

    public function testParseAfterTokenize()
    {
        $parser = \Peast\Peast::latest("a;b", array("comments" => true));
        $tokens = $parser->tokenize();
        $program = $parser->parse();
        $this->assertCount(3, $tokens);
        $this->assertCount(2, $program->getBody());
        $this->assertSame($program, $parser->parse());
        $this->assertSame($tokens, $parser->tokenize());
    }

    public function testTokenizeTwice()
    {
        $parser = \Peast\Peast::latest("a;b");
        $tokens = $parser->tokenize();
        $this->assertCount(3, $tokens);
        $this->assertSame($tokens, $parser->tokenize());
    }

    public function failedCallsProvider()
    {
        return array(
            array("parse", "parse"),
            array("parse", "tokenize"),
            array("tokenize", "parse"),
            array("tokenize", "tokenize"),
        );
    }

    /**
     * @dataProvider failedCallsProvider
     */
    public function testCallAfterFailure($first, $second)
    {
        $parser = \Peast\Peast::latest("a b");
        $exception = null;
        try {
            $parser->$first();
        } catch (\Peast\Syntax\Exception $e) {
            $exception = $e;
        }
        $this->assertNotNull($exception);

        //The following calls throw the same exception instead of continuing
        //from the point of the error
        try {
            $parser->$second();
            $this->fail("Exception expected");
        } catch (\Peast\Syntax\Exception $e) {
            $this->assertSame($exception, $e);
        }
    }
}
