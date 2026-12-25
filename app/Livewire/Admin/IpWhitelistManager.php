<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\IpWhitelist;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class IpWhitelistManager extends Component
{
    use AuthorizesAdmin;

    // Form data
    public $showCreateForm = false;
    public $ip_address = '';
    public $subnet_mask = '';
    public $description = '';

    // Editing
    public $editingEntryId = null;
    public $editIpAddress = '';
    public $editSubnetMask = '';
    public $editDescription = '';
    public $editIsActive = true;

    // Testing
    public $showTestModal = false;
    public $testIp = '';
    public $testResult = null;

    // Messages
    public $message = '';
    public $messageType = 'success';

    public function mount()
    {
        $this->authorizeAdmin();
    }

    public function createIpEntry()
    {
        $this->authorizeAdmin();
        $this->validate([
            'ip_address' => 'required|ip',
            'subnet_mask' => IpWhitelist::maskRules($this->ip_address),
            'description' => 'nullable|string|max:255',
        ]);

        $this->add($this->ip_address, $this->subnet_mask ?: 'full', $this->description ?: "IP whitelist entry: {$this->ip_address}");
        $this->cancelCreate();
        $this->showMessage('IP address added to whitelist successfully');
    }

    public function addCurrentIp()
    {
        $this->authorizeAdmin();
        $ip = request()->ip();

        if ($rule = IpWhitelist::check($ip)['rule']) {
            $this->showMessage("Your address {$ip} is already admitted by {$rule->rule()}");

            return;
        }

        $this->add($ip, 'full', "Auto-added current IP: {$ip}");
        $this->showMessage("Successfully added current IP ({$ip}) to whitelist");
    }

    public function startEdit($entryId)
    {
        $entry = IpWhitelist::find($entryId);

        if ($entry) {
            $this->editingEntryId = $entry->id;
            $this->editIpAddress = $entry->ip_address;
            $this->editSubnetMask = $entry->subnet_mask === 'full' ? '' : $entry->subnet_mask;
            $this->editDescription = $entry->description;
            $this->editIsActive = $entry->is_active;
        }
    }

    public function updateIpEntry()
    {
        $this->authorizeAdmin();
        $this->validate([
            'editIpAddress' => 'required|ip',
            'editSubnetMask' => IpWhitelist::maskRules($this->editIpAddress),
            'editDescription' => 'nullable|string|max:255',
            'editIsActive' => 'required|boolean',
        ]);

        if ($entry = $this->findEntry($this->editingEntryId)) {
            $entry->update([
                'ip_address' => $this->editIpAddress,
                'subnet_mask' => $this->editSubnetMask ?: 'full',
                'description' => $this->editDescription,
                'is_active' => $this->editIsActive,
                'updated_by' => Auth::id(),
            ]);

            $this->cancelEdit();
            $this->showMessage('IP whitelist entry updated successfully');
        }
    }

    public function toggleEntryStatus($entryId)
    {
        $this->authorizeAdmin();

        if ($entry = $this->findEntry($entryId)) {
            $entry->update(['is_active' => ! $entry->is_active, 'updated_by' => Auth::id()]);
            $this->showMessage('IP whitelist entry ' . ($entry->is_active ? 'enabled' : 'disabled') . ' successfully');
        }
    }

    public function deleteIpEntry($entryId)
    {
        $this->authorizeAdmin();

        if ($entry = $this->findEntry($entryId)) {
            $entry->delete();
            $this->showMessage('IP whitelist entry deleted successfully');
        }
    }

    /** Asks the same code that decides about real requests. */
    public function testIpAccess()
    {
        $this->authorizeAdmin();
        $this->validate(['testIp' => 'required|ip']);

        $result = IpWhitelist::check($this->testIp);

        $this->testResult = [
            'test_ip' => $this->testIp,
            'current_ip' => request()->ip(),
            'is_allowed' => $result['allowed'],
            'matched_rule' => $result['rule'] ? [
                'rule' => $result['rule']->rule(),
                'description' => $result['rule']->description,
            ] : null,
            'total_rules' => $result['rules'],
        ];
    }

    private function add(string $ip, string $mask, string $description): void
    {
        IpWhitelist::create([
            'ip_address' => $ip,
            'subnet_mask' => $mask,
            'description' => $description,
            'is_active' => true,
            'created_by' => Auth::id(),
        ]);
    }

    private function findEntry($entryId): ?IpWhitelist
    {
        $entry = IpWhitelist::find($entryId);

        if (! $entry) {
            $this->showMessage('IP entry not found', 'error');
        }

        return $entry;
    }

    public function cancelCreate()
    {
        $this->reset('showCreateForm', 'ip_address', 'subnet_mask', 'description');
        $this->resetValidation();
    }

    public function cancelEdit()
    {
        $this->reset('editingEntryId', 'editIpAddress', 'editSubnetMask', 'editDescription', 'editIsActive');
        $this->resetValidation();
    }

    public function cancelTest()
    {
        $this->reset('showTestModal', 'testIp', 'testResult');
    }

    private function showMessage($message, $type = 'success')
    {
        $this->message = $message;
        $this->messageType = $type;

        $this->dispatch('hide-message');
    }

    public function hideMessage()
    {
        $this->message = '';
    }

    public function render()
    {
        return view('admin.livewire.ip-whitelist-manager', [
            'ipEntries' => IpWhitelist::orderBy('created_at', 'desc')->get(),
        ]);
    }
}
