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
 * Tests for the covers.
 *
 * @package    local_oksigeniaayvurenda
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniaayvurenda\local\covers
 */
#[\PHPUnit\Framework\Attributes\CoversClass(covers::class)]
final class covers_test extends \advanced_testcase {
    /**
     * A JPEG already as small as covers are kept goes as it is, without GD (some servers' GD reads no WebP); a bigger
     * one is made small; what is not a picture is nothing.
     */
    public function test_prepare(): void {
        $image = imagecreatetruecolor(200, 300);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 90, 60));
        ob_start();
        imagejpeg($image, null, 85);
        $small = (string) ob_get_clean();
        $this->assertSame($small, covers::prepare($small));
        $big = imagecreatetruecolor(400, 600);
        ob_start();
        imagejpeg($big, null, 85);
        $prepared = covers::prepare((string) ob_get_clean());
        $this->assertSame(covers::HEIGHT, getimagesizefromstring($prepared)[1]);
        $this->assertNull(covers::prepare('not a picture'));
    }

    /**
     * In the family's app a list carries each cover as narrow as it draws it, made once; the whole cover otherwise, and
     * nothing when it is bigger than the page may carry (the review of 21-11, A3).
     */
    public function test_inline(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $record = $gen->create_record(['entityid' => $library->entityid]);
        $this->assertSame('', covers::inline((int) $record->id));
        $image = imagecreatetruecolor(200, 300);
        for ($y = 0; $y < 300; $y += 3) {
            imageline($image, 0, $y, 199, $y, imagecolorallocate($image, ($y * 7) % 256, ($y * 13) % 256, ($y * 3) % 256));
        }
        ob_start();
        imagejpeg($image, null, 95);
        $this->assertTrue(covers::store((int) $record->id, (string) ob_get_clean(), 'test'));
        $whole = covers::inline((int) $record->id);
        $thumb = covers::inline((int) $record->id, 200 * 1024, 100);
        $this->assertStringStartsWith('data:image/jpeg;base64,', $thumb);
        $this->assertSame(100, getimagesizefromstring(base64_decode(substr($thumb, 23)))[0]);
        $this->assertLessThan(strlen($whole), strlen($thumb));
        $this->assertSame($thumb, covers::inline((int) $record->id, 200 * 1024, 100), 'the same, kept');
        $this->assertSame('', covers::inline((int) $record->id, 10));
    }

    /**
     * A book without a cover asks for it once, in the background, and is not asked again for a while; a book with no ISBN,
     * or with a cover, is not asked.
     */
    public function test_seek_and_find(): void {
        global $DB;
        $this->resetAfterTest();
        /** @var \local_oksigeniaayvurenda_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $book = $gen->create_record(['entityid' => $library->entityid, 'title' => 'Zeta con ISBN', 'isbn' => '9780306406157']);
        $plain = $gen->create_record(['entityid' => $library->entityid, 'title' => 'Zeta sin ISBN']);
        $this->assertFalse(covers::seek((int) $plain->id));
        $this->assertTrue(covers::seek((int) $book->id));
        $this->assertFalse(covers::seek((int) $book->id));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks('\\local_oksigeniaayvurenda\\task\\find_cover'));

        // A picture with something in it: what Open Library gives when it has no cover is tiny.
        $image = imagecreatetruecolor(200, 300);
        for ($i = 0; $i < 400; $i++) {
            imagesetpixel($image, $i % 200, ($i * 7) % 300, imagecolorallocate($image, $i % 255, ($i * 3) % 255, ($i * 5) % 255));
        }
        ob_start();
        imagejpeg($image, null, 85);
        $jpeg = (string) ob_get_clean();
        $this->assertGreaterThan(1000, strlen($jpeg));
        $asked = [];
        lookup::$fetcher = function (string $url) use (&$asked, $jpeg) {
            $asked[] = $url;
            return $jpeg;
        };
        try {
            $this->assertTrue(covers::find((int) $book->id));
            $this->assertNotNull(covers::url((int) $book->id));
            // With its cover, nothing more is asked.
            $this->assertFalse(covers::find((int) $book->id));
            $this->assertCount(1, $asked);
            $this->assertStringContainsString('9780306406157', $asked[0]);
        } finally {
            lookup::$fetcher = null;
        }
        $extra = json_decode((string) $DB->get_field('local_oksigeniaayvurenda_record', 'extra', ['id' => $book->id]), true);
        $this->assertArrayHasKey('coverasked', $extra);
    }

    /**
     * A picture with something in it, as a source would give it.
     *
     * @return string
     */
    private function picture(): string {
        $image = imagecreatetruecolor(200, 300);
        for ($i = 0; $i < 400; $i++) {
            imagesetpixel($image, $i % 200, ($i * 7) % 300, imagecolorallocate($image, $i % 255, ($i * 3) % 255, ($i * 5) % 255));
        }
        ob_start();
        imagejpeg($image, null, 85);
        return (string) ob_get_clean();
    }

    /**
     * The sweep asks the most lent first, a few each time, and not again for a while; what Open Library does not have,
     * Google Books may; a source that says it was asked too much is left alone.
     */
    public function test_sweep(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $reader = $gen->create_reader(['entityid' => $library->entityid]);
        $books = [];
        foreach (['9780306406157', '9788419357977', '9788418949319'] as $n => $isbn) {
            $books[$n] = $gen->create_record(['entityid' => $library->entityid, 'title' => 'Zeta ' . $n, 'isbn' => $isbn]);
            $item = $gen->create_item(['libraryid' => $library->id, 'recordid' => $books[$n]->id]);
            for ($k = 0; $k < $n; $k++) {
                $gen->create_loan(['libraryid' => $library->id, 'itemid' => $item->id, 'readerid' => $reader->id]);
            }
        }
        $gen->create_record(['entityid' => $library->entityid, 'title' => 'Zeta sin ISBN']);
        $jpeg = $this->picture();
        $asked = [];
        lookup::$fetcher = function (string $url) use (&$asked, $jpeg) {
            $asked[] = $url;
            if (str_contains($url, 'googleapis')) {
                return json_encode(['items' => [['volumeInfo' => ['title' => 'Zeta', 'imageLinks' => [
                    'thumbnail' => 'http://books.google.com/books/content?id=abc&printsec=frontcover&img=1&zoom=1&edge=curl']]]]]);
            }
            if (str_contains($url, 'books.google.com')) {
                return $jpeg;
            }
            // Open Library only has the first one.
            return str_contains($url, '9780306406157') ? $jpeg : null;
        };
        try {
            $now = time();
            // The most lent first: the third, then the second.
            $this->assertSame([2, 2], covers::sweep($now, 2));
            $this->assertStringContainsString('9788418949319', $asked[0]);
            $this->assertStringContainsString('googleapis', $asked[1]);
            $this->assertStringContainsString('books.google.com', $asked[2]);
            $this->assertStringNotContainsString('edge=curl', $asked[2]);
            $this->assertNotNull(covers::url((int) $books[2]->id));
            $this->assertSame([1, 1], covers::sweep($now, 5));
            // Asked, all of them: nothing more for a while.
            $this->assertSame([0, 0], covers::sweep($now, 5));

            // Told to wait, it waits.
            $gen->create_record(['entityid' => $library->entityid, 'title' => 'Zeta nueva', 'isbn' => '9788411581608']);
            lookup::$fetcher = fn(string $url) => 429;
            $this->assertSame([1, 0], covers::sweep($now, 5));
            $this->assertGreaterThan(time(), (int) get_config('local_oksigeniaayvurenda', 'coverpause_openlibrary'));
        } finally {
            lookup::$fetcher = null;
        }
    }

    /**
     * Without an ISBN, the covers that may be its own are offered and never put; one of them is kept when it is chosen,
     * and nothing from elsewhere is fetched.
     */
    public function test_candidates(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $gen->create_library();
        $record = $gen->create_record(['entityid' => $library->entityid, 'title' => 'Primer día']);
        $author = $DB->insert_record('local_oksigeniaayvurenda_authority', ['entityid' => $library->entityid, 'kind' => 'author',
            'label' => 'Ruiz, Ana', 'timecreated' => time(), 'timemodified' => time()]);
        $DB->insert_record('local_oksigeniaayvurenda_recauth', ['recordid' => $record->id, 'authorityid' => $author]);
        $jpeg = $this->picture();
        $asked = [];
        lookup::$fetcher = function (string $url) use (&$asked, $jpeg) {
            $asked[] = $url;
            if (str_contains($url, 'search.json')) {
                return json_encode(['docs' => [['title' => 'Primer día', 'author_name' => ['Ana Ruiz'], 'cover_i' => 12345,
                    'first_publish_year' => 2023, 'publisher' => ['Lumen']], ['title' => 'Sin portada']]]);
            }
            if (str_contains($url, 'googleapis')) {
                return json_encode(['items' => [['volumeInfo' => ['title' => 'Primer día', 'publisher' => 'Otra',
                    'publishedDate' => '2021-03-01',
                    'imageLinks' => ['thumbnail' => 'http://books.google.com/books/content?id=x']]]]]);
            }
            return $jpeg;
        };
        try {
            $found = covers::candidates((int) $record->id);
            $this->assertStringContainsString('author=Ana%20Ruiz', $asked[0]);
            $this->assertSame(['openlibrary', 'googlebooks'], array_column($found, 'source'));
            $this->assertSame('Ana Ruiz · Lumen · 2023', $found[0]['detail']);
            $this->assertNull(covers::url((int) $record->id));
            $this->assertFalse(covers::choose((int) $record->id, 'https://example.org/cover.jpg'));
            $this->assertTrue(covers::choose((int) $record->id, $found[1]['url']));
            $this->assertNotNull(covers::url((int) $record->id));
        } finally {
            lookup::$fetcher = null;
        }
    }

    /**
     * A cover found by the title is the book's only with the same title, a year at most two away (both say one) and, when
     * both say one, the same author.
     */
    public function test_same_book(): void {
        $this->assertTrue(covers::same_book(
            '¡Un desastre de cumpleaños!',
            '2017',
            'D\'Antiochia, Martina',
            ['title' => 'Un desastre de cumpleaños', 'year' => '2018', 'authors' => 'Martina D\'Antiochia']
        ));
        $this->assertTrue(covers::same_book(
            'Diario de Greg 12. Volando voy',
            'c2017',
            '',
            ['title' => 'Diario de Greg 12. Volando voy ', 'year' => '2017-05-02', 'authors' => '']
        ));
        $this->assertTrue(covers::same_book(
            'Bob Esponja va al médico',
            '2010',
            'Hillenburg, Stephen',
            ['title' => 'Bob esponja va al médico', 'year' => '2010', 'authors' => '']
        ));
        // Another book, another time or another author.
        $this->assertFalse(covers::same_book('Superman', '1938', '', ['title' => 'Man and Superman', 'year' => '1903']));
        // A short title says little without an author.
        $this->assertFalse(covers::same_book('El faro', '2019', '', ['title' => 'El faro', 'year' => '2019',
            'authors' => 'Ana Ruiz']));
        $this->assertTrue(covers::same_book('El faro', '2019', 'Ruiz, Ana', ['title' => 'El faro', 'year' => '2019',
            'authors' => 'Ana Ruiz']));
        $this->assertFalse(covers::same_book('Luces en el mar', '2021', '', ['title' => 'Luces en el mar', 'year' => '2018']));
        $this->assertFalse(covers::same_book('Leo Leo', '', '', ['title' => 'Leo Leo', 'year' => '2019']));
        $this->assertFalse(covers::same_book('Leo Leo', '2019', '', ['title' => 'Leo Leo', 'year' => '']));
        $this->assertFalse(covers::same_book(
            'El faro',
            '2019',
            'Ruiz, Ana',
            ['title' => 'El faro', 'year' => '2019', 'authors' => 'Pedro Gómez']
        ));
    }

    /**
     * A record without an ISBN and the covers its title gives.
     *
     * @param int $loans How many times it has been lent.
     * @param string $title
     * @return \stdClass The record.
     */
    private function lent_without_isbn(int $loans, string $title): \stdClass {
        global $DB;
        $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
        $library = $DB->get_record('local_oksigeniaayvurenda_library', [], '*', IGNORE_MULTIPLE) ?: $gen->create_library();
        $record = $gen->create_record(['entityid' => $library->entityid, 'title' => $title, 'pubyear' => '2019']);
        $author = $DB->insert_record('local_oksigeniaayvurenda_authority', ['entityid' => $library->entityid,
            'kind' => 'author', 'label' => 'Ruiz, Ana', 'timecreated' => time(), 'timemodified' => time()]);
        $DB->insert_record('local_oksigeniaayvurenda_recauth', ['recordid' => $record->id, 'authorityid' => $author]);
        $reader = $gen->create_reader(['entityid' => $library->entityid]);
        $item = $gen->create_item(['libraryid' => $library->id, 'recordid' => $record->id]);
        for ($k = 0; $k < $loans; $k++) {
            $gen->create_loan(['libraryid' => $library->id, 'itemid' => $item->id, 'readerid' => $reader->id]);
        }
        return $record;
    }

    /**
     * By the title: the sure cover is put by itself and says so, and «not this one» takes it away for good; with no sure
     * one, a much lent book keeps the covers for whoever catalogues, a little lent one keeps nothing; one of them is put,
     * or none, for good.
     */
    public function test_by_title(): void {
        global $DB;
        $this->resetAfterTest();
        $jpeg = $this->picture();
        $docs = [];
        lookup::$fetcher = function (string $url) use (&$docs, $jpeg) {
            if (str_contains($url, 'search.json')) {
                return json_encode(['docs' => $docs]);
            }
            if (str_contains($url, 'googleapis')) {
                return json_encode(['items' => []]);
            }
            return $jpeg;
        };
        try {
            $sure = $this->lent_without_isbn(1, 'Luces de papel');
            $docs = [['title' => 'Luces de papel', 'author_name' => ['Ana Ruiz'], 'cover_i' => 11, 'first_publish_year' => 2020]];
            $this->assertSame('found', covers::by_title((int) $sure->id));
            $this->assertNotNull(covers::url((int) $sure->id));
            $this->assertTrue(covers::by_title_only((int) $sure->id));
            $this->assertTrue(covers::wrong((int) $sure->id));
            $this->assertNull(covers::url((int) $sure->id));
            // Not again: that cover is turned down.
            $this->assertSame('none', covers::by_title((int) $sure->id));

            // Doubtful: a year too far, another title.
            $docs = [['title' => 'El faro', 'author_name' => ['Ana Ruiz'], 'cover_i' => 21, 'first_publish_year' => 2001],
                ['title' => 'El faro del norte', 'cover_i' => 22, 'first_publish_year' => 2019]];
            $little = $this->lent_without_isbn(2, 'El faro');
            $this->assertSame('none', covers::by_title((int) $little->id));
            $this->assertSame([], covers::choices((int) $little->id));
            $much = $this->lent_without_isbn(covers::MOSTLENT, 'El faro');
            $this->assertSame('waiting', covers::by_title((int) $much->id));
            $this->assertNull(covers::url((int) $much->id));
            $choices = covers::choices((int) $much->id);
            $this->assertCount(2, $choices);
            $this->assertStringStartsWith('data:image/jpeg;base64,', $choices[0]['src']);
            $this->assertSame(1, covers::waiting((int) $much->entityid));
            $listed = covers::waiting_list((int) $much->entityid, 0, 10);
            $this->assertSame([(int) $much->id], array_column($listed, 'id'));
            $this->assertSame(covers::MOSTLENT, $listed[0]['loans']);
            $this->assertSame('Ruiz, Ana', $listed[0]['author']);
            $offer = covers::offer((int) $much->id, $choices);
            $this->assertCount(2, $offer['list']);
            $this->assertSame('chosen', covers::settle((int) $much->id, '1'));
            $this->assertNotNull(covers::url((int) $much->id));
            $this->assertFalse(covers::by_title_only((int) $much->id));
            $this->assertSame([], covers::choices((int) $much->id));
            $this->assertSame(0, covers::waiting((int) $much->entityid));

            // None of them: turned down for good.
            $other = $this->lent_without_isbn(covers::MOSTLENT, 'El faro');
            $this->assertSame('waiting', covers::by_title((int) $other->id));
            $this->assertSame('dismissed', covers::settle((int) $other->id, 'none'));
            $this->assertNull(covers::url((int) $other->id));
            $this->assertSame('none', covers::by_title((int) $other->id));
            $extra = json_decode((string) $DB->get_field('local_oksigeniaayvurenda_record', 'extra', ['id' => $other->id]), true);
            $this->assertCount(2, $extra['coverrefused']);
        } finally {
            lookup::$fetcher = null;
        }
    }

    /**
     * The sweep and the background ask also go by the title for a lent book without an ISBN; one never lent is not asked.
     */
    public function test_sweep_by_title(): void {
        $this->resetAfterTest();
        $jpeg = $this->picture();
        lookup::$fetcher = function (string $url) use ($jpeg) {
            if (str_contains($url, 'search.json')) {
                return json_encode(['docs' => [['title' => 'Primer día', 'author_name' => ['Ana Ruiz'], 'cover_i' => 31,
                    'first_publish_year' => 2019]]]);
            }
            return str_contains($url, 'googleapis') ? json_encode(['items' => []]) : $jpeg;
        };
        try {
            $lent = $this->lent_without_isbn(1, 'Primer día');
            $gen = $this->getDataGenerator()->get_plugin_generator('local_oksigeniaayvurenda');
            $never = $gen->create_record(['entityid' => $lent->entityid, 'title' => 'Primer día', 'pubyear' => '2019']);
            $this->assertFalse(covers::seek((int) $never->id));
            $this->assertTrue(covers::seek((int) $lent->id));
            $this->assertSame([0, 0], covers::sweep(time(), 5), 'asked just now, in the background');
            $this->assertTrue(covers::find_any((int) $lent->id));
            $this->assertTrue(covers::by_title_only((int) $lent->id));

            $again = $this->lent_without_isbn(2, 'Primer día');
            $this->assertSame([1, 1], covers::sweep(time(), 5));
            $this->assertNotNull(covers::url((int) $again->id));
            $this->assertNull(covers::url((int) $never->id));
        } finally {
            lookup::$fetcher = null;
        }
    }
}
