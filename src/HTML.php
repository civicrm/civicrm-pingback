<?php

namespace Pingback;

/**
 * Construct inline HTML tags.
 *
 * Ex: HTML:li(text: "hello")
 * Ex: HTML:li(text: "hello", attrs: ["class" =>"foo"])
 * Ex: HTML:li(text: ["he","llo"])
 * Ex: HTML:li(raw: "<b>Hello</b>")
 * Ex: HTML:li(raw: ["<b>","Hello","</b>"])
 * Ex: HTML:ul(raw: [HTML:li(text: "First"), HTML:li(text: "Second")])
 *
 * @method static p(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static a(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static h1(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static h2(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static h3(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static h4(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static div(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static span(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static ol(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static ul(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static li(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static th(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static tr(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static td(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static code(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static em(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static strong(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static select(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static option(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static input(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static form(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static datalist(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 * @method static none(?string $id = NULL, array $attrs = [], string|array $class = [], ?string|array $raw = NULL, ?string|array $text = NULL)
 */
class HTML {

  public static function __callStatic(string $name, array $arguments): string {
    $attrs = $arguments['attrs'] ?? [];
    if (isset($arguments['id'])) {
      $attrs['id'] = $arguments['id'];
    }
    if (isset($arguments['class'])) {
      $attrs['class'] = $arguments['class'];
    }
    if (isset($attrs['class']) && is_array($attrs['class'])) {
      $attrs['class'] = implode(' ', $attrs['class']);
    }

    if ($attrs === []) {
      $attrsStr = '';
    }
    else {
      $attrsStr = ' ' . Arrays::mapImplodeKV($attrs,
      fn($k, $v) => $k . '="' . htmlentities($v) . '"',
      ' ');
    }

    $concat = fn($v) => is_array($v) ? implode('', $v) : $v;

    $innerHTML = [];
    if (isset($arguments['raw'])) {
      $innerHTML[] = $concat($arguments['raw']);
    }
    elseif (isset($arguments[0])) {
      $innerHTML[] = $concat($arguments[0]);
    }

    if (isset($arguments['text'])) {
      $innerHTML[] = htmlentities($concat($arguments['text']));
    }
    elseif (isset($arguments[1])) {
      $innerHTML[] = htmlentities($concat($arguments[1]));
    }

    if ($name === 'none') {
      return implode('', $innerHTML);
    }

    if ($innerHTML === []) {
      return "<$name$attrsStr/>";
    }

    return "<$name$attrsStr>" . implode('', $innerHTML) . "</$name>";
  }

}
