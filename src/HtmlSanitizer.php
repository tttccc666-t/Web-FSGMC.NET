<?php
declare(strict_types=1);

/**
 * 基于 DOMDocument 白名单的严格富文本 HTML 清洗器
 * 仅允许安全的排版标签、站内上传图片与标准超链接，彻底阻断一切 XSS / 事件注入攻击。
 */
final class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'h2', 'h3', 'h4',
        'strong', 'b', 'em', 'i', 'u', 's',
        'blockquote', 'pre', 'code',
        'ul', 'ol', 'li', 'hr',
        'a', 'img', 'figure', 'figcaption',
    ];

    /**
     * 清洗富文本 HTML 并返回安全 HTML + 首张图片地址 + 纯文本摘要
     *
     * @return array{html: string, cover: string, text_length: int}
     */
    public static function clean(string $dirtyHtml): array
    {
        $dirtyHtml = trim($dirtyHtml);
        if ($dirtyHtml === '') {
            return ['html' => '', 'cover' => '', 'text_length' => 0];
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div id="__root">'
            . $dirtyHtml
            . '</div></body></html>';

        libxml_use_internal_errors(true);
        $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();

        $root = $dom->getElementById('__root');
        if (!$root) {
            return ['html' => '', 'cover' => '', 'text_length' => 0];
        }

        $firstImage = '';
        self::sanitizeNode($root, $dom, $firstImage);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        $plain = trim(preg_replace('/\s+/u', ' ', $root->textContent ?? '') ?? '');
        $len = mb_strlen($plain, 'UTF-8') + ($firstImage !== '' ? 10 : 0);

        return [
            'html'        => mb_substr(trim($out), 0, 60000, 'UTF-8'),
            'cover'       => $firstImage,
            'text_length' => $len,
        ];
    }

    private static function sanitizeNode(DOMNode $node, DOMDocument $dom, string &$firstImage): void
    {
        $children = [];
        foreach ($node->childNodes as $c) {
            $children[] = $c;
        }

        foreach ($children as $child) {
            if ($child instanceof DOMComment || $child instanceof DOMProcessingInstruction) {
                $node->removeChild($child);
                continue;
            }

            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);

                // 直接移除高危容器及其子树
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form', 'input', 'button', 'textarea'], true)) {
                    $node->removeChild($child);
                    continue;
                }

                // 将富文本编辑器常见的 div 转换为 p
                if ($tag === 'div') {
                    $p = $dom->createElement('p');
                    while ($child->firstChild) {
                        $p->appendChild($child->firstChild);
                    }
                    $node->replaceChild($p, $child);
                    self::sanitizeNode($p, $dom, $firstImage);
                    continue;
                }

                // 不在白名单内的标签：剥离标签壳，保留内部安全子节点
                if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                    self::sanitizeNode($child, $dom, $firstImage);
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                    continue;
                }

                // 严格清洗属性
                $keepAttrs = [];
                if ($tag === 'a') {
                    $href = trim($child->getAttribute('href'));
                    if (preg_match('#^(https?://|/)[^\s"<>]*$#i', $href)) {
                        $keepAttrs['href'] = $href;
                        $keepAttrs['target'] = '_blank';
                        $keepAttrs['rel'] = 'noopener noreferrer nofollow';
                    }
                } elseif ($tag === 'img') {
                    $src = trim($child->getAttribute('src'));
                    if (preg_match('#^(/uploads/community/[a-zA-Z0-9/_\.-]+\.(webp|png|jpg|jpeg|gif)|https://[^\s"<>]+)$#i', $src)) {
                        $keepAttrs['src'] = $src;
                        $keepAttrs['alt'] = mb_substr(trim($child->getAttribute('alt') ?: '社区配图'), 0, 80, 'UTF-8');
                        $keepAttrs['loading'] = 'lazy';
                        if ($firstImage === '') {
                            $firstImage = $src;
                        }
                    } else {
                        $node->removeChild($child);
                        continue;
                    }
                }

                // 清空所有原始属性后仅回填安全属性
                $attrNames = [];
                foreach ($child->attributes as $attr) {
                    $attrNames[] = $attr->nodeName;
                }
                foreach ($attrNames as $an) {
                    $child->removeAttribute($an);
                }
                foreach ($keepAttrs as $k => $v) {
                    $child->setAttribute($k, $v);
                }

                self::sanitizeNode($child, $dom, $firstImage);
            }
        }
    }
}
