<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\CodeCoverage\StaticAnalysis;

use function array_keys;
use function array_unique;
use function assert;
use function explode;
use function file_get_contents;
use function preg_match;
use function str_contains;
use PhpParser\NodeTraverser;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\Ticket;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExecutableLinesFindingVisitor::class)]
#[Small]
#[Group('static-analysis')]
final class ExecutableLinesFindingVisitorTest extends TestCase
{
    public function testExecutableLinesAreGroupedByBranch(): void
    {
        $this->doTestSelfDescribingAssert(TEST_FILES_PATH . 'source_for_branched_exec_lines.php');
    }

    #[RequiresPhp('>=8.1.0')]
    public function testExecutableLinesAreGroupedByBranchPhp81(): void
    {
        $this->doTestSelfDescribingAssert(TEST_FILES_PATH . 'source_for_branched_exec_lines_php81.php');
    }

    #[RequiresPhp('>=8.2.0')]
    public function testExecutableLinesAreGroupedByBranchPhp82(): void
    {
        $this->doTestSelfDescribingAssert(TEST_FILES_PATH . 'source_for_branched_exec_lines_php82.php');
    }

    public function testArrowFunctionIsProcessedCorrectly(): void
    {
        $source = file_get_contents(TEST_FILES_PATH . 'source_with_arrow_function.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);

        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $result = $executableLinesFindingVisitor->executableLinesGroupedByBranch();

        // The multi-line arrow function body should be an executable line
        $this->assertArrayHasKey(5, $result);
    }

    public function testEmptyForLoopIsProcessedCorrectly(): void
    {
        $source = file_get_contents(TEST_FILES_PATH . 'source_with_empty_for_loops.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);

        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $result = $executableLinesFindingVisitor->executableLinesGroupedByBranch();

        // for(;;) has no init/cond/loop, so no branch is set for the for statement
        // for(;; ++$i) has only loop part
        $this->assertNotSame([], $result);
    }

    #[Ticket('https://github.com/sebastianbergmann/phpunit/issues/6442')]
    public function testAbstractMethodDeclarationsAreNotExecutable(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_with_abstract_method.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $executableLines = $executableLinesFindingVisitor->executableLinesGroupedByBranch();

        $this->assertArrayNotHasKey(6, $executableLines);
        $this->assertArrayNotHasKey(8, $executableLines);

        $this->assertArrayHasKey(12, $executableLines);
    }

    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1335')]
    public function testDefaultValuesOfParametersOfAbstractMethodsAreNotExecutable(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_with_abstract_method_with_constant_default_values.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $this->assertSame([17], array_keys($executableLinesFindingVisitor->executableLinesGroupedByBranch()));
    }

    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/967')]
    public function testMatchArmsAreProcessedCorrectly(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_match_expression.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $this->assertSame(
            [
                8  => 2,
                9  => 3,
                10 => 4,
                11 => 5,
                12 => 6,
                13 => 7,
            ],
            $executableLinesFindingVisitor->executableLinesGroupedByBranch(),
        );
    }

    #[RequiresPhp('>=8.4.0')]
    public function testPropertyHooksAreProcessedCorrectly(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_with_property_hooks.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $executableLines     = $executableLinesFindingVisitor->executableLinesGroupedByBranch();
        $branchOperatorLines = $executableLinesFindingVisitor->branchOperatorLines();

        $this->assertArrayNotHasKey(4, $executableLines);

        $this->assertArrayNotHasKey(9, $executableLines);
        $this->assertArrayNotHasKey(9, $branchOperatorLines);

        $this->assertArrayNotHasKey(10, $executableLines);
        $this->assertArrayHasKey(11, $executableLines);
        $this->assertArrayNotHasKey(12, $executableLines);

        $this->assertArrayHasKey(17, $executableLines);
    }

    #[RequiresPhp('>=8.4.0')]
    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1230')]
    public function testShortFormPropertyHookBodyIsNotExecutable(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_with_property_hook_short_form.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $executableLines     = $executableLinesFindingVisitor->executableLinesGroupedByBranch();
        $branchOperatorLines = $executableLinesFindingVisitor->branchOperatorLines();

        $this->assertArrayNotHasKey(7, $executableLines);
        $this->assertArrayNotHasKey(7, $branchOperatorLines);

        $this->assertArrayNotHasKey(11, $executableLines);
        $this->assertArrayNotHasKey(11, $branchOperatorLines);
        $this->assertArrayNotHasKey(12, $executableLines);
        $this->assertArrayNotHasKey(12, $branchOperatorLines);
    }

    public function testEmptyMatchExpressionIsProcessedCorrectly(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_with_empty_match.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $executableLines = $executableLinesFindingVisitor->executableLinesGroupedByBranch();

        $this->assertArrayHasKey(4, $executableLines);
    }

    public function testBranchOperatorLinesAccessorReturnsLinesAddedByBranchHandlers(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_match_true_expression.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $this->assertSame(
            [
                9  => true,
                10 => true,
                11 => true,
                12 => true,
            ],
            $executableLinesFindingVisitor->branchOperatorLines(),
        );
    }

    public function testCaseStatementsAreExecutableButNotBranchOperators(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_with_switch_case.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $executableLines     = $executableLinesFindingVisitor->executableLinesGroupedByBranch();
        $branchOperatorLines = $executableLinesFindingVisitor->branchOperatorLines();

        $this->assertArrayHasKey(9, $executableLines);
        $this->assertArrayHasKey(11, $executableLines);

        $this->assertArrayNotHasKey(9, $branchOperatorLines);
        $this->assertArrayNotHasKey(11, $branchOperatorLines);
    }

    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/pull/1446')]
    public function testFirstLineOfConditionOfIfStatementIsExecutableButNotBranchOperator(): void
    {
        $executableLinesFindingVisitor = $this->visit(
            __DIR__ . '/../../../_files/source_if_condition_on_multiple_lines.php',
        );

        $executableLines     = $executableLinesFindingVisitor->executableLinesGroupedByBranch();
        $branchOperatorLines = $executableLinesFindingVisitor->branchOperatorLines();

        // The first line of the condition of an if or elseif statement only
        // holds the isset or empty keyword (6, 21, 33), a variable that is
        // the left operand of an operator on the next line (46), the object
        // of a property fetch on the next line (58), or the whole condition
        // (18)
        foreach ([6, 18, 21, 33, 46, 58] as $line) {
            $this->assertArrayHasKey($line, $executableLines);
            $this->assertArrayNotHasKey($line, $branchOperatorLines);
        }

        // The condition is a function call: its lines form one branch and
        // are marked as not executed when the driver does not report them
        foreach ([70, 71, 72, 73] as $line) {
            $this->assertLinesAreInSameBranch($executableLines, 70, $line);
            $this->assertArrayHasKey($line, $branchOperatorLines);
        }
    }

    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1156')]
    public function testStatementsConsistingOfASideEffectFreeExpressionAreNotExecutable(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_dead_scalar_literal_statement.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $executableLines     = $executableLinesFindingVisitor->executableLinesGroupedByBranch();
        $branchOperatorLines = $executableLinesFindingVisitor->branchOperatorLines();

        foreach ([8, 9, 10, 11, 12, 13] as $deadLine) {
            $this->assertArrayNotHasKey($deadLine, $executableLines);
            $this->assertArrayNotHasKey($deadLine, $branchOperatorLines);
        }

        $this->assertArrayHasKey(15, $executableLines);
    }

    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1154')]
    public function testMatchTrueDoesNotMarkOpenerAndCloserAsBranchOperatorLines(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_match_true_expression.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $executableLines     = $executableLinesFindingVisitor->executableLinesGroupedByBranch();
        $branchOperatorLines = $executableLinesFindingVisitor->branchOperatorLines();

        // The opener shares its line with the assignment to $this->result
        $this->assertArrayHasKey(8, $executableLines);
        $this->assertArrayNotHasKey(8, $branchOperatorLines);
        $this->assertArrayNotHasKey(13, $executableLines);
        $this->assertArrayHasKey(9, $executableLines);
        $this->assertArrayHasKey(10, $executableLines);
        $this->assertArrayHasKey(11, $executableLines);
        $this->assertArrayHasKey(12, $executableLines);
    }

    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1372')]
    public function testOpenerAndCloserOfMatchExpressionAreOnlyExecutableWhenTheyShareTheirLineWithOtherCode(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_with_match_expression_sharing_lines_with_other_code.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $this->assertSame(
            [4, 5, 6, 7, 13, 14],
            array_keys($executableLinesFindingVisitor->executableLinesGroupedByBranch()),
        );
    }

    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1379')]
    public function testOpenerOfMatchExpressionNestedInArmOfMatchExpressionCompiledToJumpTableIsNotExecutable(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_with_match_expression_nested_in_match_arm.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        // Lines 6 and 29 carry no opcode: the arm conditions of the outer
        // match expression are compiled into the jump table of its MATCH
        // opcode on line 4 and line 27, respectively. Line 17 carries the
        // comparison with 'array' because a match expression with a single
        // condition is not compiled to a jump table, which is also why line
        // 16 carries no opcode.
        $this->assertSame(
            [4, 5, 7, 8, 10, 17, 18, 19, 21, 27, 28, 30, 31, 33],
            array_keys($executableLinesFindingVisitor->executableLinesGroupedByBranch()),
        );
    }

    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1380')]
    public function testOpenerOfMatchExpressionIsOnlyExecutableWhenItCarriesAnOpcodeRegardlessOfHowTheFileIsCompiled(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_with_match_expression_whose_subject_has_no_opcode.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        // Line 4 carries the MATCH opcode of a jump table only when the class
        // constants were substituted at compile time. Line 13 always carries
        // it, line 22 carries the assignment, and line 33 the property fetch.
        $this->assertSame(
            [5, 6, 7, 13, 14, 15, 16, 22, 23, 24, 25, 28, 33, 34, 35, 36],
            array_keys($executableLinesFindingVisitor->executableLinesGroupedByBranch()),
        );
    }

    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1160')]
    public function testTernaryInsideSpreadDoesNotCreateSeparateBranches(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_ternary_in_spread.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $executableLines     = $executableLinesFindingVisitor->executableLinesGroupedByBranch();
        $branchOperatorLines = $executableLinesFindingVisitor->branchOperatorLines();

        foreach ([5, 6, 7, 8, 9, 10] as $line) {
            $this->assertArrayHasKey($line, $executableLines);
        }

        $branch = $executableLines[5];

        foreach ([6, 7, 8, 9, 10] as $line) {
            $this->assertArrayHasKey($line, $executableLines);
            $this->assertSame($branch, $executableLines[$line]);
        }

        foreach ([7, 8, 9] as $line) {
            $this->assertArrayNotHasKey($line, $branchOperatorLines);
        }
    }

    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1159')]
    public function testStatementsInClosureNestedInCallArgumentAreNotMarkedAsBranchOperators(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_callable_inside_call_argument.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $executableLines     = $executableLinesFindingVisitor->executableLinesGroupedByBranch();
        $branchOperatorLines = $executableLinesFindingVisitor->branchOperatorLines();

        $this->assertArrayHasKey(8, $executableLines);

        $this->assertArrayNotHasKey(8, $branchOperatorLines);
        $this->assertArrayNotHasKey(10, $branchOperatorLines);

        $this->assertArrayHasKey(11, $branchOperatorLines);
    }

    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1305')]
    public function testTernaryInsideArrayLiteralDoesNotCreateSeparateBranches(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_ternary_in_array_literal.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $executableLines     = $executableLinesFindingVisitor->executableLinesGroupedByBranch();
        $branchOperatorLines = $executableLinesFindingVisitor->branchOperatorLines();

        $this->assertArrayHasKey(5, $executableLines);

        $branch = $executableLines[5];

        foreach ([6, 7, 8, 9, 10, 11, 12, 13, 14] as $line) {
            $this->assertArrayHasKey($line, $executableLines);
            $this->assertSame($branch, $executableLines[$line]);
        }

        // The engine folds constant operands of a ternary or coalesce
        // operator into the opcode that builds the array literal, so no
        // driver can report these lines on their own
        foreach ([7, 8, 10, 11, 13] as $line) {
            $this->assertArrayNotHasKey($line, $branchOperatorLines);
        }
    }

    public function testBooleanAndInsideArrayLiteralDoesNotCreateSeparateBranches(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_boolean_and_in_array_literal.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $executableLines = $executableLinesFindingVisitor->executableLinesGroupedByBranch();

        $this->assertArrayHasKey(5, $executableLines);

        $branch = $executableLines[5];

        foreach ([6, 7, 8, 9, 10, 11] as $line) {
            $this->assertArrayHasKey($line, $executableLines);
            $this->assertSame($branch, $executableLines[$line]);
        }
    }

    public function testBooleanAndInsideSpreadDoesNotCreateSeparateBranches(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_boolean_and_in_spread.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $executableLines = $executableLinesFindingVisitor->executableLinesGroupedByBranch();

        $this->assertArrayHasKey(5, $executableLines);

        $branch = $executableLines[5];

        foreach ([6, 7, 8, 9, 10, 11] as $line) {
            $this->assertArrayHasKey($line, $executableLines);
            $this->assertSame($branch, $executableLines[$line]);
        }
    }

    public function testBooleanAndOnMultipleLinesCreatesSeparateBranchForLineOfRightOperand(): void
    {
        $executableLines = $this->executableLinesGroupedByBranch(
            __DIR__ . '/../../../_files/source_boolean_and_on_multiple_lines.php',
        );

        // Assignment
        $this->assertLinesAreInDifferentBranches($executableLines, 5, 6);
        $this->assertLinesAreInDifferentBranches($executableLines, 5, 7);
        $this->assertLinesAreInDifferentBranches($executableLines, 6, 7);

        // Arm of a ternary operator
        $this->assertLinesAreInDifferentBranches($executableLines, 15, 16);

        // Body of an arm of a match expression
        $this->assertLinesAreInDifferentBranches($executableLines, 25, 26);

        // Argument of a function call: the other lines of the function call
        // stay grouped
        $this->assertLinesAreInDifferentBranches($executableLines, 44, 45);
        $this->assertLinesAreInSameBranch($executableLines, 43, 44);
        $this->assertLinesAreInSameBranch($executableLines, 43, 46);

        // Condition of an if statement: the && starts on a line of its own
        $this->assertLinesAreInDifferentBranches($executableLines, 53, 54);
    }

    public function testBooleanOrOnMultipleLinesCreatesSeparateBranchForLineOfRightOperand(): void
    {
        $executableLines = $this->executableLinesGroupedByBranch(
            __DIR__ . '/../../../_files/source_boolean_or_on_multiple_lines.php',
        );

        // Assignment
        $this->assertLinesAreInDifferentBranches($executableLines, 5, 6);
        $this->assertLinesAreInDifferentBranches($executableLines, 5, 7);
        $this->assertLinesAreInDifferentBranches($executableLines, 6, 7);

        // Argument of a function call: the other lines of the function call
        // stay grouped
        $this->assertLinesAreInDifferentBranches($executableLines, 15, 16);
        $this->assertLinesAreInSameBranch($executableLines, 14, 15);
        $this->assertLinesAreInSameBranch($executableLines, 14, 17);

        // Element of an array literal: the grouping is kept
        $this->assertLinesAreInSameBranch($executableLines, 25, 26);

        // The left operand is a variable on a line on which no statement
        // starts: the grouping is kept
        $this->assertLinesAreInSameBranch($executableLines, 33, 34);

        // The left operand is a comparison on such a line
        $this->assertLinesAreInDifferentBranches($executableLines, 42, 43);
    }

    public function testNullsafeMethodCallOrPropertyFetchOnLineOfItsOwnCreatesSeparateBranch(): void
    {
        $executableLines = $this->executableLinesGroupedByBranch(
            __DIR__ . '/../../../_files/source_nullsafe_on_multiple_lines.php',
        );

        // Method calls
        $this->assertLinesAreInDifferentBranches($executableLines, 5, 6);
        $this->assertLinesAreInDifferentBranches($executableLines, 5, 7);
        $this->assertLinesAreInDifferentBranches($executableLines, 6, 7);

        // Property fetches
        $this->assertLinesAreInDifferentBranches($executableLines, 12, 13);
        $this->assertLinesAreInDifferentBranches($executableLines, 12, 14);
        $this->assertLinesAreInDifferentBranches($executableLines, 13, 14);

        // Method call with arguments on multiple lines: its lines stay
        // grouped
        $this->assertLinesAreInDifferentBranches($executableLines, 21, 22);
        $this->assertLinesAreInSameBranch($executableLines, 22, 23);
        $this->assertLinesAreInSameBranch($executableLines, 22, 24);

        // The object is a variable on a line on which no statement starts:
        // the grouping is kept
        $this->assertLinesAreInSameBranch($executableLines, 32, 33);

        // The object is a nullsafe method call on a variable on such a
        // line: the grouping is kept
        $this->assertLinesAreInSameBranch($executableLines, 41, 42);

        // Element of an array literal: the grouping is kept
        $this->assertLinesAreInSameBranch($executableLines, 50, 51);
    }

    public function testLineOfRightOperandOfBooleanAndIsNotMarkedAsBranchOperator(): void
    {
        $branchOperatorLines = $this->visit(
            __DIR__ . '/../../../_files/source_boolean_and_on_multiple_lines.php',
        )->branchOperatorLines();

        // Line 6 is the line of a function call, line 7 is only the line of
        // a right operand of &&
        $this->assertArrayHasKey(6, $branchOperatorLines);
        $this->assertArrayNotHasKey(7, $branchOperatorLines);
    }

    public function testTernaryInOperandOfBooleanAndInsideArrayLiteralCreatesSeparateBranches(): void
    {
        $executableLines = $this->executableLinesGroupedByBranch(
            __DIR__ . '/../../../_files/source_ternary_in_operand_of_boolean_and_in_array_literal.php',
        );

        $this->assertLinesAreInDifferentBranches($executableLines, 5, 6);
        $this->assertLinesAreInDifferentBranches($executableLines, 5, 7);
        $this->assertLinesAreInDifferentBranches($executableLines, 6, 7);
    }

    public function testBooleanAndInsideExpressionThatIsEvaluatedBeforeItIsCompiledDoesNotCreateSeparateBranch(): void
    {
        $executableLines = $this->executableLinesGroupedByBranch(
            __DIR__ . '/../../../_files/source_boolean_and_in_expression_evaluated_before_compilation.php',
        );

        // Condition of an arm of a match expression: the line of the right
        // operand stays in the branch of the body of the arm, which starts
        // on that line
        $this->assertLinesAreInSameBranch($executableLines, 8, 7);

        // Condition of a ternary operator in an element of an array literal
        $this->assertLinesAreInSameBranch($executableLines, 16, 17);

        // Operand of ! and of || in an element of an array literal
        $this->assertLinesAreInSameBranch($executableLines, 25, 26);
        $this->assertLinesAreInSameBranch($executableLines, 27, 28);

        // Initializer of a static variable
        $this->assertLinesAreInSameBranch($executableLines, 34, 35);

        // The body of a closure is compiled separately, even when the
        // closure is an element of an array literal
        $this->assertLinesAreInDifferentBranches($executableLines, 45, 46);
    }

    public function testBooleanAndWithRightOperandOnFirstLineOfGroupedLinesDoesNotCreateSeparateBranch(): void
    {
        $executableLines = $this->executableLinesGroupedByBranch(
            __DIR__ . '/../../../_files/source_boolean_and_with_right_operand_on_first_line_of_grouped_lines.php',
        );

        // The right operand starts the body of an arrow function
        $this->assertLinesAreInDifferentBranches($executableLines, 5, 6);
        $this->assertLinesAreInSameBranch($executableLines, 6, 7);

        // The line of the right operand starts an arm of a ternary operator
        $this->assertLinesAreInDifferentBranches($executableLines, 14, 15);
        $this->assertLinesAreInSameBranch($executableLines, 15, 16);

        // Both operands are in the body of an arm of a match expression:
        // the line of the right operand is split off, the other lines of
        // the body stay grouped with the line of the left operand
        $this->assertLinesAreInDifferentBranches($executableLines, 23, 24);
        $this->assertLinesAreInSameBranch($executableLines, 23, 25);
    }

    #[RequiresPhp('>=8.4.0')]
    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1305')]
    public function testLongFormPropertyHookBodyIsNotMarkedAsBranchOperator(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_with_ternary_in_property_hook.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $executableLines     = $executableLinesFindingVisitor->executableLinesGroupedByBranch();
        $branchOperatorLines = $executableLinesFindingVisitor->branchOperatorLines();

        foreach ([9, 10, 11] as $line) {
            $this->assertArrayHasKey($line, $executableLines);

            // PCOV 1.0.12 and earlier report no line of a property hook body
            $this->assertArrayNotHasKey($line, $branchOperatorLines);
        }
    }

    #[RequiresPhp('>=8.4.0')]
    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1314')]
    public function testStatementsOfLongFormPropertyHookBodiesAreGroupedByBranch(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../_files/source_with_branches_in_property_hooks.php');
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $executableLines = $executableLinesFindingVisitor->executableLinesGroupedByBranch();

        // Lines 11 ("} else {") and 13 ("}") carry no opcode, just like the
        // corresponding lines of a method body
        $this->assertSame([6, 9, 10, 12], array_keys($executableLines));

        // Neither the hooks of a property nor the arms of the if statement
        // share a branch with each other
        $this->assertCount(4, array_unique($executableLines));
    }

    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1430')]
    public function testLineThatFollowsOpeningLineOfHeredocOrNowdocIsGroupedWithItsStatement(): void
    {
        $executableLines = $this->executableLinesGroupedByBranch(
            __DIR__ . '/../../../_files/source_with_heredoc_and_nowdoc_on_multiple_lines.php',
        );

        // Of the lines of a heredoc or nowdoc, only the line that follows the
        // opening line and the closing line are executable; the nowdoc that
        // is the value of a class constant has no executable line
        $this->assertSame(
            [
                5, 6, 9,
                14, 15, 18,
                23, 24, 25, 27, 28,
                33, 34, 36,
                41, 42, 44,
                49, 50, 52, 54,
                59, 60, 62,
                67, 68, 69, 71, 72, 73,
                78, 79, 81, 83,
                88, 89, 90, 92, 93,
                98, 99, 100, 101,
                106, 107,
            ],
            array_keys($executableLines),
        );

        // return <<<'TEXT' and return <<<TEXT
        $this->assertLinesAreInSameBranch($executableLines, 5, 6);
        $this->assertLinesAreInSameBranch($executableLines, 14, 15);

        // The nowdoc starts on the line that follows the return keyword
        $this->assertLinesAreInSameBranch($executableLines, 23, 25);

        // echo, yield, .=, and the right operand of the . operator
        $this->assertLinesAreInSameBranch($executableLines, 33, 34);
        $this->assertLinesAreInSameBranch($executableLines, 41, 42);
        $this->assertLinesAreInSameBranch($executableLines, 49, 50);
        $this->assertLinesAreInSameBranch($executableLines, 59, 60);

        // Value of an array element
        $this->assertLinesAreInSameBranch($executableLines, 67, 69);

        // Right-hand side of an assignment and argument of a function call:
        // PHP attributes these statements to the line they start on
        $this->assertLinesAreInSameBranch($executableLines, 78, 79);
        $this->assertLinesAreInSameBranch($executableLines, 88, 90);

        // Heredoc with a variable
        $this->assertLinesAreInSameBranch($executableLines, 98, 99);
    }

    public function testBlankLineThatFollowsOpeningLineOfHeredocOrNowdocIsGroupedWithItsStatement(): void
    {
        $executableLines = $this->executableLinesGroupedByBranch(
            __DIR__ . '/../../../_files/source_with_heredoc_and_nowdoc_that_start_with_empty_line.php',
        );

        // PHP attributes a heredoc or nowdoc to the line that follows its
        // opening line, even when that line is blank. No other blank line is
        // executable: not the other blank lines of a heredoc or nowdoc, not
        // the blank line that follows the first line of a quoted string, and
        // not the blank line of the nowdoc that is the value of a class
        // constant
        $this->assertSame(
            [
                5, 6, 10,
                15, 16, 18,
                23, 24, 25, 28,
                33, 34, 36, 38,
                43, 45,
            ],
            array_keys($executableLines),
        );

        $this->assertLinesAreInSameBranch($executableLines, 5, 6);
        $this->assertLinesAreInSameBranch($executableLines, 15, 16);
        $this->assertLinesAreInSameBranch($executableLines, 23, 24);
        $this->assertLinesAreInSameBranch($executableLines, 33, 34);
    }

    /**
     * @return array<int, int>
     */
    private function executableLinesGroupedByBranch(string $filename): array
    {
        return $this->visit($filename)->executableLinesGroupedByBranch();
    }

    private function visit(string $filename): ExecutableLinesFindingVisitor
    {
        $source = file_get_contents($filename);
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        return $executableLinesFindingVisitor;
    }

    /**
     * @param array<int, int> $executableLines
     */
    private function assertLinesAreInSameBranch(array $executableLines, int $line, int $otherLine): void
    {
        $this->assertArrayHasKey($line, $executableLines);
        $this->assertArrayHasKey($otherLine, $executableLines);
        $this->assertSame($executableLines[$line], $executableLines[$otherLine]);
    }

    /**
     * @param array<int, int> $executableLines
     */
    private function assertLinesAreInDifferentBranches(array $executableLines, int $line, int $otherLine): void
    {
        $this->assertArrayHasKey($line, $executableLines);
        $this->assertArrayHasKey($otherLine, $executableLines);
        $this->assertNotSame($executableLines[$line], $executableLines[$otherLine]);
    }

    private function doTestSelfDescribingAssert(string $filename): void
    {
        $source = file_get_contents($filename);
        assert($source !== false);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodes  = $parser->parse($source);
        assert($nodes !== null);
        $executableLinesFindingVisitor = new ExecutableLinesFindingVisitor($source);

        $traverser = new NodeTraverser;
        $traverser->addVisitor($executableLinesFindingVisitor);
        $traverser->traverse($nodes);

        $executableLinesGroupedByBranch = $executableLinesFindingVisitor->executableLinesGroupedByBranch();

        $linesFromSource = explode("\n", $source);
        $expected        = [];

        $branch = 0;

        foreach ($linesFromSource as $lineNumber => $line) {
            if (str_contains($line, 'LINE_ADDED_IN_TEST')) {
                $expected[1 + $lineNumber] = $branch;

                continue;
            }

            if (1 !== preg_match('#^\s*[^/].+// (?<branchIncrement>[+-]?\d+)$#', $line, $matches)) {
                continue;
            }

            $branch += (int) ($matches['branchIncrement']);
            $expected[1 + $lineNumber] = $branch;
        }

        $this->assertEquals(
            $expected,
            $executableLinesGroupedByBranch,
        );
    }
}
