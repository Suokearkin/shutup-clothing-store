<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\Product;
use App\Models\Subscriber;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $totalOrders = Order::count();
        $totalRevenue = Order::whereNotIn('status', Order::UNPAID_OR_VOID)->sum('total');
        $totalProducts = Product::count();
        $soldOutProducts = Product::where('stock', '<=', 0)->count();
        $totalSubscribers = Subscriber::count();
        $unreadMessages = ContactMessage::whereNull('read_at')->count();

        $recentOrders = Order::orderBy('created_at', 'desc')->limit(5)->get();

        return view('admin.dashboard', compact(
            'totalOrders',
            'totalRevenue',
            'totalProducts',
            'soldOutProducts',
            'totalSubscribers',
            'unreadMessages',
            'recentOrders',
        ));
    }
}
