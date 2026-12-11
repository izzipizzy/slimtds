<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Admin\Form\CampaignForm;
use App\Admin\Repository\CampaignRepository;

final class CreateCampaignTool implements WriteToolInterface
{
    public function __construct(
        private readonly CampaignForm $form,
        private readonly CampaignRepository $campaigns,
    ) {}

    public function name(): string
    {
        return 'create_campaign';
    }

    public function description(): string
    {
        return 'Create a campaign (a traffic link /<slug>) with no flows yet; until flows are added every click goes to '
            . 'the trash mode. Returns its id, slug and public URL. ' . WriteSupport::SLUG_RULE;
    }

    public function idempotent(): bool
    {
        return false;
    }

    public function inputSchema(): array
    {
        $modes = [];
        foreach (WriteSupport::TRASH_MODES as $k => $v) {
            $modes[] = "{$k} = {$v}";
        }
        return Schema::object([
            'name'       => ['type' => 'string', 'description' => 'Up to 120 characters.'],
            'slug'       => ['type' => 'string', 'pattern' => '^[a-zA-Z0-9]{3,16}$', 'description' => WriteSupport::SLUG_RULE],
            'trash_mode' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 7, 'description' => 'What clicks no flow matches get. Default 0. ' . implode('; ', $modes) . '.'],
            'trash_url'  => ['type' => 'string', 'description' => 'Required by trash modes 1, 4, 5, 6, 7: an absolute URL (macros allowed) or {offer:<name|id>}.'],
            'is_active'  => ['type' => 'boolean', 'description' => 'Default true.'],
            'notes'      => ['type' => 'string'],
        ], ['name']);
    }

    public function call(array $args): array
    {
        $name = WriteSupport::optionalString($args, 'name');
        if ($name === null || $name === '') {
            throw new ToolError('"name" is required.');
        }
        $trashMode = $args['trash_mode'] ?? 0;
        if (!is_int($trashMode)) {
            throw new ToolError('"trash_mode" must be an integer 0-7.');
        }
        $data = [
            'name'       => $name,
            'slug'       => WriteSupport::optionalString($args, 'slug') ?? '',
            'trash_mode' => $trashMode,
            'trash_url'  => WriteSupport::optionalString($args, 'trash_url') ?? '',
            'notes'      => WriteSupport::optionalString($args, 'notes') ?? '',
            'is_active'  => WriteSupport::optionalBool($args, 'is_active') ?? true,
        ];
        if ($data['trash_url'] !== '' && preg_match('/^\{offer:[^}]+\}$/', $data['trash_url']) !== 1) {
            WriteSupport::requireHttp($data['trash_url'], 'trash_url');
        }
        $errors = $this->form->validate($data, null);
        if ($errors !== []) {
            WriteSupport::reject($errors);
        }
        $c = $this->campaigns->create($data);
        return [
            'id'         => $c->id,
            'slug'       => $c->slug,
            'name'       => $c->name,
            'url'        => WriteSupport::campaignUrl($c->slug),
            'is_active'  => $c->isActive,
            'trash_mode' => WriteSupport::TRASH_MODES[$c->trashMode] ?? (string)$c->trashMode,
        ];
    }
}
