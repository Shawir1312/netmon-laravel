<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function edit(Request $request)
    {
        return view('admin.account', ['user' => $request->user(), 'users' => User::orderBy('username')->get()]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $v = $request->validate([
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users')->ignore($user->id)],
            'current_password' => 'required|current_password',
            'password' => 'nullable|string|min:6|confirmed',
        ]);
        $user->username = $v['username'];
        if (! empty($v['password'])) $user->password = Hash::make($v['password']);
        $user->save();
        return back()->with('ok', 'Akun diperbarui.');
    }

    public function storeUser(Request $request)
    {
        $v = $request->validate([
            'new_username' => 'required|string|max:50|alpha_dash|unique:users,username',
            'new_password' => 'required|string|min:6',
        ]);
        User::create(['name' => $v['new_username'], 'username' => $v['new_username'], 'email' => $v['new_username'].'@netmon.local', 'password' => Hash::make($v['new_password'])]);
        return back()->with('ok', 'Admin baru ditambahkan.');
    }

    public function destroyUser(Request $request, User $user)
    {
        if ($user->id === $request->user()->id) return back()->with('err', 'Tidak bisa menghapus akun sendiri.');
        $user->delete();
        return back()->with('ok', 'Admin dihapus.');
    }
}
