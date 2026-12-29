<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use LdapRecord\Models\ActiveDirectory\User as LdapUser;
use Illuminate\Support\Facades\Hash;

class ImportLdapUsers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ldap:import-users';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import users from LDAP and store them in the database with is_admin = 0';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $ldapUsers = LdapUser::whereNotNull('sAMAccountName')->get(); // Fetch all LDAP users

        foreach ($ldapUsers as $ldapUser) {
            $email = strtolower($ldapUser->mail);
            $username = strtolower($ldapUser->sAMAccountName);

            // Skip users without an email
            if (!$email) {
                $this->warn("Skipping user {$username} (No email found)");
                continue;
            }

            // Check if user already exists in the database
            $user = User::where('email', $email)->orWhere('username', $username)->first();

            if (!$user) {
                // Create new operator user
                User::create([
                    'name' => $ldapUser->getFirstAttribute('cn'), // Common Name
                    'email' => $email,
                    'username' => $username,
                    'password' => Hash::make('defaultPassword123!'), // Set a default password (LDAP login ignores this)
                    'is_admin' => 0, // Mark as operator
                ]);
                $this->info("Imported: $username ($email)");
            } else {
                $this->info("Already exists: $username ($email)");
            }
        }

        $this->info('LDAP User Import Completed.');
    }
}
