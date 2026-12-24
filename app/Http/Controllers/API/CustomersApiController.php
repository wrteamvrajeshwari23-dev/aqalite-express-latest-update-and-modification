<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class CustomersApiController extends Controller
{
    public function getCustomers(Request $request)
    {

        $limit = min(max((int) $request->get('limit', 5), 1), 1000); // clamped: a caller cannot ask for every row
        // Page-based callers send `page`; offset-based callers send `offset`
        $offset = $request->has('page') ? (max(1, (int) $request->get('page')) - 1) * max(1, (int) $limit) : $request->get('offset', 0);

        $query = User::where('status', '!=', 2);

        // Optional list filters (Customers page): ?status=1 (active) / 0 (inactive); ?start_date / ?end_date (Y-m-d) on the
        // joined date, both ends inclusive.
        if ($request->filled('status') && in_array((string) $request->input('status'), ['0', '1'], true)) {
            $query->where('status', (int) $request->input('status'));
        }
        foreach (['start_date' => 'startOfDay', 'end_date' => 'endOfDay'] as $param => $edge) {
            if ($request->filled($param)) {
                try {
                    $day = \Carbon\Carbon::createFromFormat('Y-m-d', (string) $request->input($param))->{$edge}();
                    $query->where('created_at', $param === 'start_date' ? '>=' : '<=', $day);
                } catch (\Throwable $e) {
                    // not a Y-m-d date: ignored
                }
            }
        }

        if ($request->has('search')) {
            $searchTerm = $request->input('search');
            $query->where(function ($query) use ($searchTerm) {
                $query->where('name', 'like', '%' . $searchTerm . '%')
                    ->orWhere('email', 'like', '%' . $searchTerm . '%')
                    ->orWhere('mobile', 'like', '%' . $searchTerm . '%')
                    ->orWhere('balance', 'like', '%' . $searchTerm . '%')
                    ->orWhere('referral_code', 'like', '%' . $searchTerm . '%')
                    ->orWhere('friends_code', 'like', '%' . $searchTerm . '%')
                    ->orWhere('status', 'like', '%' . $searchTerm . '%');
            });
        }

        // Apply sorting
        if ($request->has('sort_by')) {
            // Only the columns the list shows: any other name (password, tokens ...) would leak its order through the sort.
            $sortColumn = in_array($request->input('sort_by'), ['id', 'name', 'email', 'mobile', 'balance', 'status', 'type', 'created_at'], true)
                ? $request->input('sort_by') : 'id';
            $sortDirection = strtolower((string) $request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
            $query->orderBy($sortColumn, $sortDirection);
        }

        // Get the total count for pagination
        $total = $query->count();
        if ($request->has('limit')) {
            $query->offset(max(0, (int) $offset))->limit(max(1, (int) $limit));
        }
        $customers = $query->get();

        $customersForResponse = $customers->map(function (User $user) {
            $row = $user->toArray();
            $rawCreated = $user->getAttributes()['created_at'] ?? null;
            if ($rawCreated !== null && $rawCreated !== '') {
                $row['created_at'] = CommonHelper::formatDateTime($rawCreated);
            }
            return $row;
        });

        return CommonHelper::responseWithData($customersForResponse, $total);
    }
    public function changeStatus(Request $request)
    {
        if (isset($request->id)) {
            $customers = User::find($request->id);
            if ($customers) {
                $customers->status = ($customers->status == 1) ? 0 : 1;
                $customers->save();
                // A deactivated customer must lose the tokens already issued (the app would otherwise keep working).
                if ((int) $customers->status === 0) {
                    CommonHelper::revokeUserTokens($customers);
                }
                return CommonHelper::responseSuccess('customers_status_updated_successfully');
            } else {
                return CommonHelper::responseSuccess('customer_record_not_found');
            }
        }
    }
}
