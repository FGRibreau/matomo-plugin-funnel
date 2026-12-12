<?php

namespace Piwik\Plugins\FunnelInsights\tests\Matomo;

use PHPUnit\Framework\TestCase;
use Piwik\ArchiveProcessor;
use Piwik\DataTable;
use Piwik\Db;
use Piwik\Plugins\FunnelInsights\Archiver;

/**
 * Aggregates a funnel record over a period with the real DataTable of Matomo: the day archive stores
 * dropoff_urls as a JSON string, and Matomo sums every column unless the archiver passes a rule.
 */
class DropoffUrlsAggregationTest extends TestCase
{
    private const FUNNEL_ID = 7;

    protected function tearDown(): void
    {
        Db::setDatabaseObject(null);
    }

    /**
     * November 2026 aggregates the day of the 1st, then the week of the 2nd to the 8th, then the
     * days at the end of the month. A week archived before the fix holds 0 (string + string).
     */
    public function testSumsUrlCountsAcrossDaysAndAWeekStoredAsZero(): void
    {
        $table = $this->aggregate(array(
            $this->subPeriodBlob('2026-11-01', '2026-11-01', 3, json_encode(array('localhost/exit-a' => 2, 'localhost/exit-b' => 1))),
            $this->subPeriodBlob('2026-11-02', '2026-11-08', 4, 0),
            $this->subPeriodBlob('2026-11-30', '2026-11-30', 5, json_encode(array('localhost/exit-a' => 3, 'localhost/exit-c' => 4))),
        ));

        $row = $table->getRowFromLabel('0');
        $this->assertSame(12, $row->getColumn('visits'));
        $this->assertSame(
            array('localhost/exit-a' => 5, 'localhost/exit-c' => 4, 'localhost/exit-b' => 1),
            json_decode($row->getColumn('dropoff_urls'), true)
        );
    }

    public function testKeepsTheHundredUrlsWithTheHighestCounts(): void
    {
        $firstDay = array();
        $secondDay = array();
        for ($i = 1; $i <= 80; $i++) {
            $firstDay['localhost/a' . $i] = $i;
            $secondDay['localhost/b' . $i] = 100 + $i;
        }
        $secondDay['localhost/a80'] = 1000;

        $table = $this->aggregate(array(
            $this->subPeriodBlob('2026-11-01', '2026-11-01', 1, json_encode($firstDay)),
            $this->subPeriodBlob('2026-11-03', '2026-11-03', 1, json_encode($secondDay)),
        ));

        $urls = json_decode($table->getRowFromLabel('0')->getColumn('dropoff_urls'), true);
        $this->assertCount(100, $urls);
        $this->assertSame(1080, $urls['localhost/a80']);
        $this->assertSame(1080, reset($urls), 'the most frequent URL comes first');
        $this->assertSame(180, $urls['localhost/b80']);
        $this->assertSame(61, $urls['localhost/a61'], 'a61 has the 100th highest count');
        $this->assertArrayNotHasKey('localhost/a60', $urls);
    }

    /**
     * Runs Archiver::aggregateMultipleReports with a processor that aggregates the sub-period
     * blobs through Matomo's own code (ArchiveProcessor::getAggregatedDataTableMapFromBlobs).
     */
    private function aggregate(array $blobs): DataTable
    {
        Db::setDatabaseObject(new class {
            public function fetchAll($sql, $bind = array())
            {
                return array(array('idfunnel' => 7, 'idsite' => 1, 'active' => 1, 'steps_json' => '[]'));
            }
        });

        $processor = new class ($blobs) extends ArchiveProcessor {
            /** @var array */
            private $blobs;
            /** @var DataTable[] */
            public $aggregated = array();

            public function __construct(array $blobs)
            {
                $this->blobs = $blobs;
            }

            public function getParams()
            {
                return new class {
                    public function getSite()
                    {
                        return new class {
                            public function getId()
                            {
                                return 1;
                            }
                        };
                    }
                };
            }

            public function aggregateDataTableRecords(
                $recordNames,
                $maximumRowsInDataTableLevelZero = null,
                $maximumRowsInSubDataTable = null,
                $defaultColumnToSortByBeforeTruncation = null,
                &$columnsAggregationOperation = null,
                $columnsToRenameAfterAggregation = null,
                $countRowsRecursive = true,
                array $countLeafRows = [],
                ?callable $postAggregationTransform = null
            ) {
                $this->aggregated[$recordNames] = $this->getAggregatedDataTableMapFromBlobs(
                    new \ArrayIterator($this->blobs),
                    $columnsAggregationOperation,
                    $columnsToRenameAfterAggregation,
                    $recordNames
                );
                return array();
            }
        };

        (new Archiver($processor))->aggregateMultipleReports();

        return $processor->aggregated['FunnelInsights_Funnel_' . self::FUNNEL_ID];
    }

    /**
     * One sub-period archive of the funnel record, as aggregateDayReport serializes it.
     *
     * @param string|int $dropoffUrls JSON string of a day, or 0 for a week aggregated before the fix
     */
    private function subPeriodBlob(string $date1, string $date2, int $visits, $dropoffUrls): array
    {
        $table = new DataTable();
        $table->addRowsFromSimpleArray(array(array(
            'visits' => $visits, 'entries' => $visits, 'exits' => $visits, 'proceeded' => 0, 'skips' => 0,
            'time_spent' => 0, 'time_hits' => 0, 'dropoff_urls' => $dropoffUrls, 'label' => '0',
        )));

        return array(
            'idsite' => 1,
            'name' => 'FunnelInsights_Funnel_' . self::FUNNEL_ID,
            'date1' => $date1,
            'date2' => $date2,
            'value' => $table->getSerialized()[0],
        );
    }
}
