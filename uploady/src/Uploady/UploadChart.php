<?php

namespace Uploady;

/**
 * The uploads of the last days, weeks or months for the dashboard
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class UploadChart
{
    /**
     * Days that an admin can select. The last one shows whole months
     */
    public const PERIODS = [7, 30, 90, 365];

    /**
     * The bars of the chart
     *
     * @var array
     */
    private array $bars;

    /**
     * Upload chart class constructor
     *
     * @param \Uploady\Handler\UploadHandler $upload
     *  An object from the UploadHandler class
     * @param int $days
     *  One of the periods
     * @return void
     */
    public function __construct($upload, private int $days)
    {
        $this->bars = $this->createBars();

        foreach ($upload->countPerDay($this->getStart()) as $day => [$files, $bytes]) {
            foreach ($this->bars as &$bar) {
                if ($day >= $bar['from'] && $day <= $bar['to']) {
                    $bar['files'] += $files;
                    $bar['bytes'] += $bytes;
                    break;
                }
            }

            unset($bar);
        }
    }

    /**
     * Read the period from the address
     *
     * @param mixed $days
     *  The value
     * @return int
     *  Return 30 if it is not one of the periods
     */
    public static function parsePeriod($days): int
    {
        return is_string($days) && in_array((int) $days, self::PERIODS, true) ? (int) $days : 30;
    }

    /**
     * Get the bars
     *
     * @return array
     *  Return from, to, label, files and bytes of each bar, the oldest first
     */
    public function getBars(): array
    {
        return $this->bars;
    }

    /**
     * Get the first day
     *
     * @return string
     */
    public function getStart(): string
    {
        return $this->bars[0]['from'];
    }

    /**
     * Get the last day
     *
     * @return string
     */
    public function getEnd(): string
    {
        return end($this->bars)['to'];
    }

    /**
     * Get the sum of all bars
     *
     * @param string $metric
     *  files or bytes
     * @return int
     */
    public function getTotal($metric): int
    {
        return array_sum(array_column($this->bars, $metric));
    }

    /**
     * Get the values of the lines behind the bars
     *
     * @param string $metric
     *  files or bytes
     * @return array
     *  Return round values from 0 to at least the highest bar
     */
    public function getScale($metric): array
    {
        $highest = max(1, ...array_column($this->bars, $metric));
        // 1 MB, 2 MB and 5 MB are round values, but not 1000000 bytes
        $unit = $metric === 'bytes' ? 1024 ** min(4, (int) floor(log($highest, 1024))) : 1;
        $step = $highest / $unit / 4;
        $power = 10 ** floor(log10($step));

        foreach ([1, 2, 5, 10] as $factor) {
            if ($factor * $power >= $step) {
                $step = $factor * $power;
                break;
            }
        }

        // There are no half files
        $step = ($unit === 1 ? max(1, $step) : $step) * $unit;

        return array_map(fn($line) => $line * $step, range(0, (int) ceil($highest / $step)));
    }

    /**
     * Create the bars without values
     *
     * Many small bars can't be read or selected on a phone, so long periods have weeks
     * and months.
     *
     * @return array
     */
    private function createBars(): array
    {
        $bars = [];

        if ($this->days === 365) {
            for ($i = 11; $i >= 0; $i--) {
                $month = strtotime("first day of -{$i} months");
                $bars[] = $this->createBar(date('Y-m-d', $month), $i === 0 ? date('Y-m-d') : date('Y-m-t', $month), date('Y-m', $month));
            }

            return $bars;
        }

        $length = $this->days > 30 ? 7 : 1;

        for ($last = 0; $last < $this->days; $last += $length) {
            $first = min($last + $length, $this->days) - 1;
            $from = strtotime("-{$first} days");
            $bars[] = $this->createBar(date('Y-m-d', $from), date('Y-m-d', strtotime("-{$last} days")), date('m-d', $from));
        }

        return array_reverse($bars);
    }

    /**
     * Create a bar without values
     *
     * @param string $from
     *  The first day
     * @param string $to
     *  The last day
     * @param string $label
     *  The text below the bar
     * @return array
     */
    private function createBar($from, $to, $label): array
    {
        return ['from' => $from, 'to' => $to, 'label' => $label, 'files' => 0, 'bytes' => 0];
    }
}
