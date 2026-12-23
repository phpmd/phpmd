<?php

/**
 * This file is part of PHP Mess Detector.
 *
 * Copyright (c) Manuel Pichler <mapi@phpmd.org>.
 * All rights reserved.
 *
 * Licensed under BSD License
 * For full copyright and license information, please see the LICENSE file.
 * Redistributions of files must retain the above copyright notice.
 *
 * @author Manuel Pichler <mapi@phpmd.org>
 * @copyright Manuel Pichler. All rights reserved.
 * @license https://opensource.org/licenses/bsd-license.php BSD License
 * @link http://phpmd.org/
 */

namespace PHPMD\Node;

use PDepend\Source\AST\ASTClass;
use PDepend\Source\AST\ASTTraitUseStatement;

/**
 * Wrapper around PHP_Depend's class objects.
 *
 * @extends AbstractTypeNode<ASTClass>
 */
class ClassNode extends AbstractTypeNode
{
    /**
     * Returns imported trait methods after class overrides and trait precedence.
     *
     * @return list<MethodNode>
     */
    public function getImportedTraitMethods(): array
    {
        $uses = [];
        foreach ($this->getNode()->getChildren() as $child) {
            if ($child instanceof ASTTraitUseStatement) {
                $uses[] = $child;
            }
        }

        $declaredMethods = array_fill_keys(array_map('strtolower', $this->getMethodNames()), true);
        $methods = [];

        foreach ($uses as $use) {
            foreach ($use->getAllMethods() as $method) {
                if (isset($declaredMethods[strtolower($method->getImage())])) {
                    continue;
                }

                foreach ($uses as $otherUse) {
                    if ($otherUse->hasExcludeFor($method)) {
                        continue 2;
                    }
                }

                $methods[] = new MethodNode($method);
            }
        }

        return $methods;
    }
}
