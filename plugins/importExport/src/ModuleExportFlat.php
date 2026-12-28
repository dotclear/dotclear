<?php

/**
 * @package     Dotclear
 *
 * @copyright   Olivier Meunier & Association Dotclear
 * @copyright   AGPL-3.0
 */
declare(strict_types=1);

namespace Dotclear\Plugin\importExport;

use Exception;
use Dotclear\App;
use Dotclear\Database\Statement\SelectStatement;
use Dotclear\Helper\File\Zip\Zip;
use Dotclear\Helper\Network\Http;
use Dotclear\Plugin\blogroll\Blogroll;

/**
 * @brief   The default export flat module handler.
 * @ingroup importExport
 */
class ModuleExportFlat extends Module
{
    protected function setInfo(): void
    {
        $this->type        = 'export';
        $this->name        = __('Flat file export');
        $this->description = __('Exports a blog or a full Dotclear installation to flat file.');
    }

    private function temporaryExportFilename(): string
    {
        return App::config()->varRoot() . '/.backup_' . bin2hex(random_bytes(20));
    }

    public function process(string $do): void
    {
        // Export a blog
        if ($do === 'export_blog' && App::auth()->check(App::auth()->makePermissions([
            App::auth()::PERMISSION_ADMIN,
        ]), App::blog()->id())) {
            $fullname = $this->temporaryExportFilename();
            $con      = App::db()->con();
            $blog_id  = $con->escapeStr(App::blog()->id());

            try {
                $exp = new FlatExport($con, $fullname, $con->prefix());
                if (!is_resource($exp->fp)) {
                    throw new Exception(__('Unable to create output file.'));
                }

                $public_path = App::blog()->settings()->get('system')->getStr('public_path', false);

                fwrite($exp->fp, '///DOTCLEAR|' . App::config()->dotclearVersion() . "|single\n");

                $sql = new SelectStatement();

                $exp->export(
                    'category',
                    $sql
                        ->from($con->prefix() . App::blog()->categories()::CATEGORY_TABLE_NAME)
                        ->where('blog_id = ' . $sql->quote($blog_id, false))
                        ->statement()
                );

                $sql = new SelectStatement();

                $exp->export(
                    'link',
                    $sql
                        ->from($con->prefix() . Blogroll::LINK_TABLE_NAME)
                        ->where('blog_id = ' . $sql->quote($blog_id, false))
                        ->statement()
                );

                $sql = new SelectStatement();

                $exp->export(
                    'setting',
                    $sql
                        ->from($con->prefix() . App::blogWorkspace()::NS_TABLE_NAME)
                        ->where('blog_id = ' . $sql->quote($blog_id, false))
                        ->statement()
                );

                $sql = new SelectStatement();

                $exp->export(
                    'post',
                    $sql
                        ->from($con->prefix() . App::blog()::POST_TABLE_NAME)
                        ->where('blog_id = ' . $sql->quote($blog_id, false))
                        ->statement()
                );

                $sql = new SelectStatement();

                $exp->export(
                    'meta',
                    $sql
                        ->column(['meta_id', 'meta_type', 'M.post_id'])
                        ->from([
                            $sql->as($con->prefix() . App::meta()::META_TABLE_NAME, 'M'),
                            $sql->as($con->prefix() . App::blog()::POST_TABLE_NAME, 'P'),
                        ])
                        ->where('P.post_id = M.post_id')
                        ->and('P.blog_id = ' . $sql->quote($blog_id, false))
                        ->statement()
                );

                $sql = new SelectStatement();

                $exp->export(
                    'media',
                    $sql
                        ->from($con->prefix() . App::postMedia()::MEDIA_TABLE_NAME)
                        ->where('media_path = ' . $sql->quote($public_path))
                        ->statement()
                );

                $sql = new SelectStatement();

                $exp->export(
                    'post_media',
                    $sql
                        ->column(['media_id', 'M.post_id'])
                        ->from([
                            $sql->as($con->prefix() . App::postMedia()::POST_MEDIA_TABLE_NAME, 'M'),
                            $sql->as($con->prefix() . App::blog()::POST_TABLE_NAME, 'P'),
                        ])
                        ->where('P.post_id = M.post_id')
                        ->and('P.blog_id = ' . $sql->quote($blog_id, false))
                        ->statement()
                );

                $sql = new SelectStatement();

                $exp->export(
                    'ping',
                    $sql
                        ->column(['ping.post_id', 'ping_url', 'ping_dt'])
                        ->from([
                            $sql->as($con->prefix() . App::trackback()::PING_TABLE_NAME, 'ping'),
                            $sql->as($con->prefix() . App::blog()::POST_TABLE_NAME, 'P'),
                        ])
                        ->where('P.post_id = ping.post_id')
                        ->and('P.blog_id = ' . $sql->quote($blog_id, false))
                        ->statement()
                );

                $sql = new SelectStatement();

                $exp->export(
                    'comment',
                    $sql
                        ->column('C.*')
                        ->from([
                            $sql->as($con->prefix() . App::blog()::COMMENT_TABLE_NAME, 'C'),
                            $sql->as($con->prefix() . App::blog()::POST_TABLE_NAME, 'P'),
                        ])
                        ->where('P.post_id = C.post_id')
                        ->and('P.blog_id = ' . $sql->quote($blog_id, false))
                        ->statement()
                );

                # --BEHAVIOR-- exportSingle -- FlatExport, string
                App::behavior()->callBehavior('exportSingleV2', $exp, $blog_id);

                App::session()->set('export_file', $fullname);
                App::session()->set('export_filename', $_POST['file_name']);
                App::session()->set('export_filezip', !empty($_POST['file_zip']));
                Http::redirect($this->getURL() . '&do=ok');
            } catch (Exception $e) {
                @unlink($fullname);

                throw $e;
            }
        }

        // Export all content
        if ($do === 'export_all' && App::auth()->isSuperAdmin()) {
            $fullname = $this->temporaryExportFilename();

            try {
                $exp = new FlatExport(App::db()->con(), $fullname, App::db()->con()->prefix());

                if (!is_resource($exp->fp)) {
                    throw new Exception(__('Unable to create output file.'));
                }

                fwrite($exp->fp, '///DOTCLEAR|' . App::config()->dotclearVersion() . "|full\n");
                $exp->exportTable('blog');
                $exp->exportTable('category');
                $exp->exportTable('link');
                $exp->exportTable('setting');
                $exp->exportTable('user');
                $exp->exportTable('pref');
                $exp->exportTable('permissions');
                $exp->exportTable('post');
                $exp->exportTable('meta');
                $exp->exportTable('media');
                $exp->exportTable('post_media');
                $exp->exportTable('log');
                $exp->exportTable('ping');
                $exp->exportTable('comment');
                $exp->exportTable('spamrule');
                $exp->exportTable('version');

                # --BEHAVIOR-- exportFull -- FlatExport
                App::behavior()->callBehavior('exportFullV2', $exp);

                App::session()->set('export_file', $fullname);
                App::session()->set('export_filename', $_POST['file_name']);
                App::session()->set('export_filezip', !empty($_POST['file_zip']));
                Http::redirect($this->getURL() . '&do=ok');
            } catch (Exception $e) {
                @unlink($fullname);

                throw $e;
            }
        }

        // Send file content
        if ($do === 'ok') {
            $export_file = is_string($export_file = App::session()->get('export_file')) ? $export_file : '';
            if ($export_file === '' || !file_exists($export_file)) {
                throw new Exception(__('Export file not found.'));
            }

            ob_end_clean();

            $export_filename = is_string($export_filename = App::session()->get('export_filename')) ? $export_filename : '';

            if (str_ends_with($export_filename, '.zip')) {
                $export_filename = substr($export_filename, 0, -4);
                App::session()->set('export_filename', $export_filename);
            }

            // Flat export (without zipping it)
            if (!(bool) App::session()->get('export_filezip')) {
                header('Content-Disposition: attachment;filename=' . $export_filename);
                header('Content-Type: text/plain; charset=UTF-8');
                readfile($export_file);

                unlink($export_file);
                App::session()->unset('export_file', 'export_filename', 'export_filezip');
                dotclear_exit();
            }

            // Zip export
            $file_zipname = $export_filename . '.zip';

            try {
                $fp  = fopen('php://output', 'wb');
                $zip = new Zip($fp);
                $zip->addFile($export_file, $export_filename);

                header('Content-Disposition: attachment;filename=' . $file_zipname);
                header('Content-Type: application/x-zip');

                $zip->write();

                unlink($export_file);
                dotclear_exit();
            } catch (Exception $e2) {
                @unlink($export_file);

                throw new Exception(__('Failed to compress export file.'), previous: $e2);
            } finally {
                unset($zip, $file_zipname);
                App::session()->unset('export_file', 'export_filename');
            }
        }
    }

    public function gui(): void
    {
        // No GUI here, see Export(Blog|Full)MaintenanceTask
    }
}
