<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\StockTransaction;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

class StockTransactionExportController extends Controller
{
    public function exportPdf(Request $request)
    {
        try {
            $query = StockTransaction::with(['product', 'user']);

            // Filter by type
            if ($request->filled('type')) {
                $query->where('type', $request->type);
            }

            // Filter by status
            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            // Filter by product
            if ($request->filled('product')) {
                $query->where('product_id', $request->product);
            }

            // Handle period type and date filters
            if ($request->filled('period')) {
                $now = Carbon::now();
                
                switch ($request->period) {
                    case 'daily':
                        $query->whereDate('created_at', $request->filled('dateFrom') 
                            ? Carbon::parse($request->dateFrom)
                            : $now);
                        break;
                    case 'monthly':
                        $month = $request->filled('dateFrom') 
                            ? Carbon::parse($request->dateFrom)->startOfMonth()
                            : $now->startOfMonth();
                        $query->whereYear('created_at', $month->year)
                              ->whereMonth('created_at', $month->month);
                        break;
                    case 'yearly':
                        $year = $request->filled('dateFrom') 
                            ? Carbon::parse($request->dateFrom)->year
                            : $now->year;
                        $query->whereYear('created_at', $year);
                        break;
                }
            } else {
                // Use date range if period is not specified
                if ($request->filled('dateFrom')) {
                    $query->whereDate('created_at', '>=', $request->dateFrom);
                }
                if ($request->filled('dateTo')) {
                    $query->whereDate('created_at', '<=', $request->dateTo);
                }
            }

            $transactions = $query->orderBy('created_at', 'desc')->get();

            // Prepare title based on filters
            $title = 'Laporan Transaksi Stok';
            $subtitle = $this->generateSubtitle($request);

            $pdf = Pdf::loadView('exports.stock-transactions-pdf', [
                'transactions' => $transactions,
                'title' => $title,
                'subtitle' => $subtitle
            ]);

            $filename = 'stock-transactions-' . ($request->type ?? 'all') . '-' . now()->format('Y-m-d') . '.pdf';
            return $pdf->download($filename);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    private function generateSubtitle(Request $request)
    {
        $parts = [];

        if ($request->filled('type')) {
            $parts[] = 'Tipe: ' . ucfirst($request->type);
        }

        if ($request->filled('period')) {
            switch ($request->period) {
                case 'daily':
                    $date = $request->filled('dateFrom') 
                        ? Carbon::parse($request->dateFrom)->format('d/m/Y')
                        : Carbon::now()->format('d/m/Y');
                    $parts[] = "Periode: Harian ($date)";
                    break;
                case 'monthly':
                    $date = $request->filled('dateFrom')
                        ? Carbon::parse($request->dateFrom)->format('F Y')
                        : Carbon::now()->format('F Y');
                    $parts[] = "Periode: Bulanan ($date)";
                    break;
                case 'yearly':
                    $year = $request->filled('dateFrom')
                        ? Carbon::parse($request->dateFrom)->year
                        : Carbon::now()->year;
                    $parts[] = "Periode: Tahunan ($year)";
                    break;
            }
        } elseif ($request->filled('dateFrom') || $request->filled('dateTo')) {
            $dateRange = 'Periode: ';
            if ($request->filled('dateFrom')) {
                $dateRange .= Carbon::parse($request->dateFrom)->format('d/m/Y');
            }
            $dateRange .= ' - ';
            if ($request->filled('dateTo')) {
                $dateRange .= Carbon::parse($request->dateTo)->format('d/m/Y');
            }
            $parts[] = $dateRange;
        }

        return implode(' | ', $parts);
    }
}
