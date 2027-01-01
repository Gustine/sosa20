<?php
/**
 * webtrees: online genealogy
 * Copyright (C) 2026 webtrees development team
 * GPLv3 https://www.gnu.org/licenses/gpl-3.0.html
 */

/**
 * Module Display Sosa - Copyright (C) 2012 André DUMAS http://www.adumas.1s.fr/wt/
 * AD 2014-03-17 sosa-2-5-2 for WT 1-5-2
 */

/**
 * http://gustine.eu/mode_emploi/sosa.php
 * MR 2014-10 update for webtrees 1.6.0 and addition of local language translation.
 * MR 2015-03 update for webtrees 1.7.0 (namespace usage). All functions are combined in a single file.
 * MR 2022-01 update for webtrees 2.0 and 2.1 (doesn’t work with webtrees 1.7).
 * MR 2023-03 use vesta_extended_relationships if exists.
 * MR 2023-07 add close relationship to me (registered user only).
 * bernatbanyuls 2024-09 translations into Spanish and Catalan.
 * MR 2024-11 webtrees 2.2 compatibility update.
 * MR 2024-11 compact mode : hide the title of the Sosa block.
 * MR 2025-02 if img/symbols.png is present, add small fan-shaped diagrams and display the relevant great-grandparent.
 * MR 2025-05 the memory used by the update is limited to avoid overflows and the calculation is stopped when all the Sosa numbers have been found.
 * MR 2025-06 new algorithm slower but better suited to large numbers of generations.
 * MR 2025-06 bug in update.phtml : ($gen+1).
 * RickM 2025-09 management of feminine ordinal number suffixes (generation).
 * MR 2025-10 if img/image.png is present, display the user's Sosa numbers (requires adding a column to the wt_sosa table).
 * MR 2025-10 built-in help page instead of a link to gustine.eu.
 * MR 2025-11 a settings page makes it easy to manage multiple trees (profile image, symbols, number of generations).
 * MR 2025-11 when neither vesta_extended_relationship nor relationship-chart are enabled.
 * MR 2025-12 when memory_limit == -1 (no limit).
 * MR 2026-01 when vesta_extended_relationship is enabled but vesta_common is disabled.
 * MR 2026-09 adds a database schema and increases the size of `sosa_xref` to 20 characters, consistent with the webtrees core.
 * MR 2026-11 error when web crawlers try to access the help page of a private tree.
 ┌─────────────────────────────────────────────────────────────────────────────────────────┐
 │ MR 2026-12 webtrees 2.3 compatibility update                                            │
 │            latest-version.txt instead of GuzzleHttp                                     │
 │            Registry::container() instead of new UserService()                           │
 │            Translation::fromPhpFile                                                     │
 │            use Fisharebest\Database\DB instead of Illuminate\Database\Capsule\Manager   │
 └─────────────────────────────────────────────────────────────────────────────────────────┘
 */

declare(strict_types=1);
namespace Fisharebest\Webtrees;

use Fig\Http\Message\StatusCodeInterface;
use Fisharebest\Database\DB as BaseDB;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\I18N\Translation;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleConfigInterface;
use Fisharebest\Webtrees\Module\ModuleConfigTrait;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Module\ModuleSidebarInterface;
use Fisharebest\Webtrees\Module\ModuleSidebarTrait;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Services\UserService;
use Fisharebest\Webtrees\View;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Webtrees;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * A sidebar to show Sosa-Stradonitz informations of an individual
 */
class SosaModule extends AbstractModule implements ModuleConfigInterface, ModuleCustomInterface, ModuleSidebarInterface
{
	use ModuleConfigTrait;
	use ModuleCustomTrait;
	use ModuleSidebarTrait;
// ┌─ webtrees 2.3 ───────────────────────────────
	public const CUSTOM_VERSION = '2026.12.31';
	public const GITHUB_REPO = 'Gustine/sosa20';
	public const SOSA_SCHEMA = '3';
// └──────────────────────────────────────────────

	// Github API URL to get the information about the latest releases
	public const LATEST_VERSION_URL = 'https://raw.githubusercontent.com/'. self::GITHUB_REPO . '/main/latest-version.txt';

	/** @var TreeService */
	private $tree_service;

	/**
	 * How should this module be identified in the control panel, etc.?
	 * @return string
	 */
	public function title(): string
	{
		return I18N::translate('Sosa-Stradonitz (Ahnentafel)');
	}

	/**
	 * A sentence describing what this module does.
	 * @return string
	 */
	public function description(): string
	{
		return I18N::translate('A sidebar showing Sosa-Stradonitz number of individuals.');
	}

	/**
	 * The person or organisation who created this module.
	 * @return string
	 */
	public function customModuleAuthorName(): string
	{
		return 'gustine@ovh.fr';
	}

	/**
	 * The version of this module (format : 123.123.123)
	 * @return string
	 */
	public function customModuleVersion(): string
	{
		return self::CUSTOM_VERSION;
	}

	/**
	 * Fetch the latest version of this module.
	 * @return string
	 */
	public function customModuleLatestVersion(): string
	{
		return Registry::cache()->file()->remember(
			$this->name() . '-latest-version',
			function (): string {
				$latest = trim((string) @file_get_contents(self::LATEST_VERSION_URL));

				if (preg_match('/^v?(\d+\.\d+\.\d+(?:[-+][A-Za-z0-9.\-]+)?)$/', $latest, $match) === 1) {
					return $match[1];
				}

				return $this->customModuleVersion();
			},
			86400
		);
	}

	/**
	 * A URL that will provide the latest stable version of this module.
	 * @return string
	 */
	public function customModuleLatestVersionUrl(): string
	{
		return self::LATEST_VERSION_URL;
	}

	/**
	 * Where to get support for this module.
	 * @return string
	 */
	public function customModuleSupportUrl(): string
	{
		return 'https://github.com/' . self::GITHUB_REPO;
	}

	/**
	 * Bootstrap the module
	 */
	public function boot(): void
	{
		// Register a namespace for our views.
		View::registerNamespace($this->name(), $this->resourcesFolder() . 'views/');
	}

	public function __construct(TreeService $tree_service)
	{
		$this->tree_service = $tree_service;
	}

	/**
	 * Where does this module store its resources
	 * @return string
	 */
	public function resourcesFolder(): string
	{
		return __DIR__ . '/resources/';
	}

	/**
	 * The default position for this sidebar. It can be changed in the control panel.
	 * @return int
	 */
	public function defaultSidebarOrder(): int
	{
		return -1;
	}

	/**
	 * @param Individual $individual
	 * @return bool
	 */
	public function hasSidebarContent(Individual $individual): bool
	{
		return true;
	}

	/**
	 * Load this sidebar synchronously.
	 *
	 * @param Individual $individual
	 * @return string
	 */
	public function getSidebarContent(Individual $individual): string
	{
		// Detects if the module vesta_extended_relationships is installed AND enabled, AND if vesta_common is enabled.
		$status_extended = DB::query(table: 'module')
			->whereEqual('module_name', '_vesta_extended_relationships_')
			->value('status') ;
		$status_common = DB::query(table: 'module')
			->whereEqual('module_name', '_vesta_common_')
			->value('status') ;
		if ( ($status_extended === 'enabled') && ($status_common === 'enabled') && file_exists(__DIR__ . '/../vesta_extended_relationships/module.php') ) $vesta_extended = 1; 
		else {
			$status = DB::query(table: 'module')
				->whereEqual('module_name', 'relationships_chart')
				->value('status') ;
			if ($status === 'enabled') $vesta_extended = 0; else $vesta_extended = -1;
		}
		$tree = $individual->tree();
		$tree_id = $tree->id();
		$ssbranch_gen = (int) $this->getPreference($tree_id . '-ssbranch_level', '3') +1;

		$symbols_file = $this->getPreference($tree_id . '-symbols_file', 'symbols8.png');
		if ( ($symbols_file !== '') && file_exists(__DIR__ . '/resources/img/' . $symbols_file) ) $urlsymbols = $this->assetUrl('img/' . $symbols_file);
		else $urlsymbols = '';

		$own_numbers = $this->getPreference($tree_id . '-own_numbers', '1');

		$profile_file = $this->getPreference($tree_id . '-profile_file', 'image.webp');
		if ( ($profile_file !== '') && file_exists(__DIR__ . '/resources/img/' . $profile_file) ) $urlimage = $this->assetUrl('img/' . $profile_file);
		else $urlimage = '';

		// Get the signed in user
		$user_service = Registry::container()->get(UserService::class);
		$user = $user_service->find(Auth::id());

		/*
		   schema 0: the sosa table does not exist
		   schema 1: biginteger(‘sosa_num’) was introduced in version 2025-05
		   schema 2: the sosa_user column was introduced in version 2025-06
		   schema 3: string(‘sosa_xref’, 20)
		*/
		$old_schema = $this->getPreference('schema', '0');
		if ($old_schema === '0') {
			if (DB::schema()->hasTable('sosa')) {
				if (DB::schema()->hasColumn('sosa', 'user_id')) $old_schema = '2';
				else $old_schema = '1';
			}
		}
		$schema = self::SOSA_SCHEMA;

		return view($this->name() . '::sidebar', [
			'individual' => $individual,
			'vesta_extended' => $vesta_extended,
			'ssbranch_gen' => $ssbranch_gen,
			'urlsymbols' => $urlsymbols,
			'own_numbers' => (int) $own_numbers,
			'urlimage' => $urlimage,
			'user' => $user,
			'old_schema' => $old_schema,
			'schema' => $schema,
		]);
	}

	/**
	 * The getUpdateAction function replies to "action=Update".
	 *
	 * title : (required!) the title of the called view
	 * bk_gid : identifier of the current gedcom
	 * bk_xref : xref of the current individual (we want to go back to his page after processing)
	 * up_gid : identifier of the gedcom to update
	 * up_xref : root xref of the gedcom to update
	 * user_id : identifier of the user to update
	 * @return ResponseInterface
	 */
	public function getUpdateAction(ServerRequestInterface $request): ResponseInterface
	{
		$bk_gid = $request->getQueryParams()['bk_gid'];
		$bk_xref = $request->getQueryParams()['bk_xref'];
		$up_gid = $request->getQueryParams()['up_gid'];
		$up_xref = $request->getQueryParams()['up_xref'];
		$user_id = $request->getQueryParams()['user_id'];

		$tree = Registry::container()->get(TreeService::class)->find(intval($bk_gid, 10));

		return $this->viewResponse($this->name() . '::update', [
			'title' => I18N::translate("Updating Sosa numbers"),
			'tree' => $tree,
			'bk_xref' => $bk_xref,
			'up_gid' => $up_gid,
			'up_xref' => $up_xref,
			'user_id' => $user_id,
		]);
	}

	/**
	 * The getMigrateAction function replies to "action=Migrate".
	 *
	 * title : (required!) the title of the called view
	 * bk_gid : identifier of the current gedcom
	 * bk_xref : xref of the current individual (we want to go back to his page after processing)
	 * @return ResponseInterface
	 */
	public function getMigrateAction(ServerRequestInterface $request): ResponseInterface
	{
		$bk_gid = $request->getQueryParams()['bk_gid'];
		$bk_xref = $request->getQueryParams()['bk_xref'];

		$tree = Registry::container()->get(TreeService::class)->find(intval($bk_gid, 10));

		$old_schema = $this->getPreference('schema', '0');
		if ($old_schema === '0') {
			if (DB::schema()->hasTable('sosa')) {
				if (DB::schema()->hasColumn('sosa', 'user_id')) $old_schema = '2';
				else $old_schema = '1';
			}
		}
		$schema = self::SOSA_SCHEMA;
		$this->setPreference('schema', $schema);

		return $this->viewResponse($this->name() . '::migration', [
			'title' => I18N::translate("Migration"),
			'tree' => $tree,
			'bk_xref' => $bk_xref,
			'old_schema' => $old_schema,
			'schema' => $schema,
		]);
	}

	/**
	 * The getHelpAction function replies to "action=Help".
	 *
	 * title : (required!) the title of the called view
	 * urlsymbols : if absent, grandparents are not displayed
	 * urlimage : if absent, numbers related to the user are not displayed
	 * bk_gid : identifier of the current gedcom
	 * bk_xref : xref of the current individual (we want to go back to his page after processing)
	 * @return ResponseInterface
	 */
	public function getHelpAction(ServerRequestInterface $request): ResponseInterface
	{
		try { // some web crawlers try to access this page directly
			// Back to previous page
			$bk_gid = $request->getQueryParams()['bk_gid'];
			$bk_xref = $request->getQueryParams()['bk_xref'];

			$tree = Registry::container()->get(TreeService::class)->find(intval($bk_gid, 10));

			$ssbranch_gen = (int) $this->getPreference($bk_gid . '-ssbranch_level', '3') +1;

			$symbols_file = $this->getPreference($bk_gid . '-symbols_file', 'symbols8.png');
			if ( ($symbols_file !== '') && file_exists(__DIR__ . '/resources/img/' . $symbols_file) ) $urlsymbols = $this->assetUrl('img/' . $symbols_file);
			else $urlsymbols = '';

			$own_numbers = $this->getPreference($bk_gid . '-own_numbers', '1');

			$profile_file = $this->getPreference($bk_gid . '-profile_file', 'image.webp');
			if ( ($profile_file !== '') && file_exists(__DIR__ . '/resources/img/' . $profile_file) ) $urlimage = $this->assetUrl('img/' . $profile_file);
			else $urlimage = '';

			// Get the signed in user
			$user_service = Registry::container()->get(UserService::class);
			$user = $user_service->find(Auth::id());

			// Check for help.png
			if ( file_exists(__DIR__ . '/resources/img/help.png') ) $urlhelp = $this->assetUrl('img/help.png');
			else $urlhelp = '';

			$version = self::CUSTOM_VERSION;

			return $this->viewResponse($this->name() . '::help', [
				'title' => I18N::translate("Help"),
				'tree' => $tree,
				'ssbranch_gen' => $ssbranch_gen,
				'urlsymbols' => $urlsymbols,
				'own_numbers' => (int) $own_numbers,
				'urlimage' => $urlimage,
				'urlhelp' => $urlhelp,
				'user' => $user,
				'bk_xref' => $bk_xref,
				'version' => $version,
			]);
		} catch (Throwable) {
			return $this->viewResponse($this->name() . '::help', ['title' => I18N::translate("Help") . " → 403",]);
		}
	}

	/**
	 * This administration page can be accessed from Control panel / All modules
	 *
	 * @param ServerRequestInterface $request
	 * @return ResponseInterface
	 */
	public function getAdminAction(ServerRequestInterface $request): ResponseInterface
	{
		$this->layout = 'layouts/administration';

		$tree_id = $this->getPreference('last-tree-id', '');

		try {
			$tree = $this->tree_service->find((int)$tree_id);
		} catch (Throwable $ex) {
			// the last tree saved doesn't exist anymore. Use the first tree instead.
			$tree = $this->tree_service->all()->first();
			$tree_id = $tree->id();

			// remove settings from non existing tree from the database
			DB::table('module_setting')
				->where('module_name', '=', $this->name())
				->where('setting_name', 'LIKE', '' . $this->getPreference('last-tree-id') . '-%' )
				->delete();

			// reset the last tree id
			$this->setPreference('last-tree-id', '');
		}
		$reset_param = $this->getPreference($tree_id . '-reset_param', '0');

		if ($reset_param === '1') {
			return $this->viewResponse($this->name() . '::settings', [
				'all_trees'      => $this->tree_service->all(),
				'title'          => $this->title(),
				'tree_id'        => $tree_id,
				'ssbranch_level' => '3',
				'symbols_file'   => 'symbols8.png',
				'own_numbers'    => '1',
				'profile_file'   => 'image.webp',
				'reset_param'    => $reset_param,
			]);
		}
		else {
			$ssbranch_level = $this->getPreference($tree_id . '-ssbranch_level', '3');
			$symbols_file = $this->getPreference($tree_id . '-symbols_file', 'symbols8.png');
			$own_numbers = $this->getPreference($tree_id . '-own_numbers', '1');
			$profile_file = $this->getPreference($tree_id . '-profile_file', 'image.webp');

			return $this->viewResponse($this->name() . '::settings', [
				'all_trees'      => $this->tree_service->all(),
				'title'          => $this->title(),
				'tree_id'        => $tree_id,
				'ssbranch_level' => $ssbranch_level,
				'symbols_file'   => $symbols_file,
				'own_numbers'    => $own_numbers,
				'profile_file'   => $profile_file,
				'reset_param'    => $reset_param,
			]);
		}
	}

	/**
	 * Save the user preference.
	 *
	 * @param ServerRequestInterface $request
	 * @return ResponseInterface
	 */
	public function postAdminAction(ServerRequestInterface $request): ResponseInterface
	{
		$params = (array) $request->getParsedBody();

		// store the preferences in the database when editing the form
		$tree_id = $params['tree-id'];
		$this->setPreference('last-tree-id', $tree_id);

		if ($params['refresh'] === '1') {
			$this->setPreference($tree_id . '-reset_param', $params['reset_param'] ?? '0');
		}
		if ($params['save'] === '1') {
			$this->setPreference($tree_id . '-reset_param', '0');
			$this->setPreference($tree_id . '-ssbranch_level', $params['ssbranch_level']);
			$this->setPreference($tree_id . '-symbols_file', $params['symbols_file']);
			$this->setPreference($tree_id . '-own_numbers', $params['own_numbers']);
			$this->setPreference($tree_id . '-profile_file', $params['profile_file']);

			$message = I18N::translate('The settings for the family tree “%s” have been updated.', $this->title());
			FlashMessages::addMessage($message, 'success');
		}

		return redirect($this->getConfigLink());
	}


	/**
	 * Additional/updated translations.
	 * @param string $language
	 * @return array
	 */
	public function customTranslations(string $language): array
	{
		$langPhpFile = $this->resourcesFolder() . 'lang/' . $language . '.php';
		if (is_readable($langPhpFile)) {
			return Translation::fromPhpFile($langPhpFile)->toArray();
		}
		return [];
	}

}; // end class

if (version_compare(Webtrees::VERSION, '2.3', '<')) {
	FlashMessages::addMessage('This version of module ’sosa20’ requires webtrees ≥ 2.3. Use https://github.com/Gustine/sosa20/releases/tag/2026.09.30 instead.', 'success');
	return;
}

return Registry::container()->get(SosaModule::class);
