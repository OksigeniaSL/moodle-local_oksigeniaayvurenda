<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_oksigeniaayvurenda\local;

/**
 * Tests for the frame of every page: the site's notice.
 *
 * @package    local_oksigeniaayvurenda
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniaayvurenda\local\shell
 */
#[\PHPUnit\Framework\Attributes\CoversClass(shell::class)]
final class shell_test extends \advanced_testcase {
    /**
     * Nothing until the site writes a notice; then the notice, as text and never as markup.
     */
    public function test_site_notice(): void {
        $this->resetAfterTest();
        $this->assertSame('', shell::site_notice());
        set_config('sitenotice', '   ', 'local_oksigeniaayvurenda');
        $this->assertSame('', shell::site_notice());
        set_config('sitenotice', 'Demo abierta: <b>todo</b> se borra cada noche.', 'local_oksigeniaayvurenda');
        $html = shell::site_notice();
        $this->assertStringContainsString('class="ayv-sitenotice"', $html);
        $this->assertStringContainsString('Demo abierta: &lt;b&gt;todo&lt;/b&gt; se borra cada noche.', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }

    /**
     * The library of a page from its address; without it, the only library whoever looks has; else the home, never
     * Moodle's error (DIA-11).
     */
    public function test_library_ref(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $one = $gen->create_library(['slug' => 'sola']);
        $this->setAdminUser();
        $_GET['library'] = 'otra';
        $this->assertSame('otra', shell::library_ref());
        unset($_GET['library']);
        $this->assertSame('sola', shell::library_ref());
        $gen->create_library(['slug' => 'segunda']);
        \cache::make('local_oksigeniaayvurenda', 'access')->purge();
        $this->expectException(\moodle_exception::class);
        shell::library_ref();
        unset($one);
    }

    /**
     * Every script the page writes carries its nonce, the same all through the page; one that slipped in with a text
     * would not (seg-salida 3).
     */
    public function test_scripts_carry_the_nonce(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $library = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda')->create_library();
        $PAGE->set_url(new \moodle_url('/local/oksigeniaayvurenda/index.php'));
        $nonce = shell::nonce();
        $this->assertSame($nonce, shell::nonce());
        $this->assertMatchesRegularExpression('#^[A-Za-z0-9+/]{22}==$#', $nonce);
        foreach ([[], ['bare' => true, 'scripts' => ['selfloan']]] as $options) {
            ob_start();
            shell::output('Prueba', '<p>Algo</p>', $library, '', $options);
            $html = ob_get_clean();
            preg_match_all('/<script\b[^>]*>/', $html, $tags);
            $this->assertNotEmpty($tags[0]);
            foreach ($tags[0] as $tag) {
                $this->assertTrue(str_contains($tag, ' src="') || str_contains($tag, 'nonce="' . $nonce . '"'), $tag);
            }
        }
    }

    /**
     * The tab says the page and then the library, joined as Moodle joins its own, and the front page of a library
     * says its name once.
     */
    public function test_tab(): void {
        global $PAGE;
        $sep = \moodle_page::TITLE_SEPARATOR;
        $this->assertSame('Mostrador' . $sep . 'Biblioteca Faro', shell::tab('Mostrador', 'Biblioteca Faro'));
        $this->assertSame('Biblioteca Faro', shell::tab('Biblioteca Faro', 'Biblioteca Faro'));
        $this->assertSame(
            'Mi estantería' . $sep . '3 B' . $sep . 'Biblioteca Faro',
            shell::tab('Mi estantería · 3 B', 'Biblioteca Faro')
        );
        $this->assertSame('Entrar', shell::tab('Entrar', ''));
        $this->resetAfterTest();
        $this->setAdminUser();
        $library = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda')->create_library();
        $PAGE->set_url(new \moodle_url('/local/oksigeniaayvurenda/index.php'));
        $name = format_string($library->name, true, ['escape' => false]);
        foreach (['Mostrador' => 'Mostrador' . $sep . $name, $name => $name] as $title => $tab) {
            ob_start();
            shell::output($title, '<p>Algo</p>', $library);
            $html = ob_get_clean();
            $this->assertStringContainsString('<title>' . s($tab) . '</title>', $html);
            $this->assertStringNotContainsString(' · ', preg_replace('#^.*<title>|</title>.*$#s', '', $html));
        }
    }
}
